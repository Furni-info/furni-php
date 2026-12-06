<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Fiber;
use Furni\Cache\Cache;
use Furni\Client;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Execution\Scheduling\Flight;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Support\Deadline;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Tests\Support\BatchTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\Synthetic\SyntheticData;
use Furni\Tests\Support\Synthetic\SyntheticEnrichedQuery;
use Furni\Tests\Support\Synthetic\SyntheticWorld;
use PHPUnit\Framework\TestCase;

/**
 * The Fiber scheduler, concurrently() and in-flight coalescing, proven deterministically with a
 * batch-recording transport, a FakeClock and a FakeSleeper.
 */
final class SchedulerTest extends TestCase
{
    private BatchTransport $transport;

    private FakeClock $clock;

    private FakeSleeper $sleeper;

    /** @var array<string, int> path => calls */
    private array $calls = [];

    /** @param array<string, list<Response>> $scripted path => responses in order (then the default) */
    private function client(array $scripted = [], ?Profile $profile = null, bool $cache = false, ?SyntheticWorld $world = null): Client
    {
        $this->calls = [];
        $world ??= SyntheticWorld::entries(5);
        $this->transport = new BatchTransport(function (Request $r) use (&$scripted, $world): Response {
            $path = (string) parse_url($r->url, PHP_URL_PATH);
            $this->calls[$path] = ($this->calls[$path] ?? 0) + 1;
            if (isset($scripted[$path]) && $scripted[$path] !== []) {
                return array_shift($scripted[$path]);
            }

            return match ($path) {
                '/v1/meta/health' => MockResponse::json(200, Fixtures::json('meta.health.json'), ['Cache-Control' => 'public, max-age=5', 'X-Request-Id' => '01HEALTH'.($this->calls[$path])]),
                '/v1/meta/quota' => MockResponse::json(200, Fixtures::json('meta.quota.json'), ['Cache-Control' => 'private, no-store']),
                '/v1/hotels' => MockResponse::json(200, Fixtures::json('hotels.json'), ['Cache-Control' => 'public, max-age=30', 'X-RateLimit-Cost' => '1']),
                default => $world($r),
            };
        });
        $this->clock = new FakeClock();
        $this->sleeper = new FakeSleeper($this->clock);

        return Furni::client('k', transport: $this->transport, clock: $this->clock, sleeper: $this->sleeper, profile: $profile, cache: $cache ? Cache::memory() : Cache::none());
    }

    // ---- concurrency, ordering, bounds ----

    public function test_independent_tasks_go_out_together_and_results_keep_input_order(): void
    {
        $client = $this->client();
        $this->transport->reverseCompletion = true;

        [$health, $hotels, $page] = $client->concurrently(
            fn() => $client->meta()->health()->get(),
            fn() => $client->hotels()->list(),
            fn() => $client->meta()->changelog()->page(limit: 2),
        );

        self::assertCount(1, $this->transport->batches, 'one concurrent batch');
        self::assertCount(3, $this->transport->batches[0], 'all three requests in flight together');
        // Tasks of different types destructure to a union: narrow as usual.
        self::assertInstanceOf(\Furni\Results\Meta\Health::class, $health);
        self::assertInstanceOf(\Furni\Results\Hotels\HotelList::class, $hotels);
        self::assertInstanceOf(\Furni\Results\Page::class, $page);
        self::assertFalse($health->isOk());
        self::assertCount(9, $hotels);
        self::assertCount(2, $page);
        self::assertSame([], $this->transport->singles);
    }

    public function test_relation_requests_of_one_terminal_run_as_one_concurrent_wave_after_the_root(): void
    {
        $client = $this->client();
        $page = SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes)->page(limit: 4);

        self::assertSame(['https://api.furni.info/v1/meta/changelog?limit=4'], $this->transport->singles, 'the root alone, first');
        self::assertCount(1, $this->transport->batches);
        self::assertCount(4, $this->transport->batches[0], 'then all four relations together');
        self::assertSame(2, $page->execution()->waves);
        self::assertSame(['notes for 0', 'notes for 1', 'notes for 2', 'notes for 3'], $page->map(static fn($e) => $e->notes->text), 'in entity order');
    }

    public function test_max_in_flight_bounds_every_batch(): void
    {
        $client = $this->client(profile: Profile::interactive()->with(maxInFlight: 2));
        SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes)->page(limit: 5);

        // A batch never exceeds maxInFlight, so no request waits for a slot inside the transport
        // (where its deadline could not be enforced): 5 relation requests go out as 2, 2, 1.
        self::assertSame([2, 2, 1], array_map('count', $this->transport->batches));
        foreach ($this->transport->limits as $limit) {
            self::assertLessThanOrEqual(2, $limit);
        }
    }

    public function test_a_retry_wait_never_blocks_other_ready_work(): void
    {
        $profile = Profile::interactive()->with(unavailableRetries: 1, unavailableMaxWait: 5.0);
        $client = $this->client(['/v1/meta/health' => [MockResponse::problem(503, 'temporarily-unavailable', 'Preparing.', ['retry_after_s' => 2], ['Retry-After' => '2'])]], $profile);

        [$health, $hotels] = $client->concurrently(
            fn() => $client->meta()->health()->get(),
            fn() => [$client->hotels()->list(), $this->clock->monotonic()],
        );

        self::assertIsArray($hotels);
        self::assertInstanceOf(\Furni\Results\Meta\Health::class, $health);
        self::assertSame(0.0, $hotels[1], 'the hotels task finished before any waiting happened');
        self::assertSame([2.0], $this->sleeper->sleeps(), 'one timer wait, only once nothing else could run');
        self::assertCount(2, $this->transport->batches);
        self::assertCount(1, $this->transport->batches[1], 'only the retry in the second batch');
        self::assertFalse($health->isOk());
        self::assertSame(1, $health->execution()->retries);
    }

    // ---- coalescing ----

    public function test_concurrent_identical_requests_share_one_physical_request(): void
    {
        $client = $this->client();

        $batch = $client->concurrently(
            fn() => $client->meta()->health()->get(),
            fn() => $client->meta()->health()->get(),
        );
        [$leader, $joiner] = $batch->toArray();

        self::assertSame(1, $this->transport->dispatched(), 'one physical dispatch');
        self::assertSame(1, $batch->dispatches());
        self::assertFalse($leader->response()->coalesced());
        self::assertTrue($joiner->response()->coalesced());
        self::assertSame($leader->response()->requestId(), $joiner->execution()->steps[0]->sharedRequestId);
        self::assertSame([1, 1, 0], [$leader->execution()->requests, $leader->execution()->network, $leader->execution()->coalesced]);
        self::assertSame([1, 0, 1, 0], [$joiner->execution()->requests, $joiner->execution()->network, $joiner->execution()->coalesced, $joiner->execution()->cost]);
        $report = $batch->execution();
        self::assertSame([2, 1, 1], [$report->requests, $report->network, $report->coalesced], 'two consumers, one physical request, charged once');
        self::assertEquals($leader->raw(), $joiner->raw());
        self::assertSame(0, $client->runtime()->coalescing->outstanding());
    }

    public function test_a_later_repeat_is_not_coalesced_it_follows_cache_policy(): void
    {
        $client = $this->client(cache: true);
        $client->concurrently(fn() => $client->meta()->health()->get(), fn() => $client->meta()->health()->get());
        $later = $client->meta()->health()->get();

        self::assertFalse($later->response()->coalesced());
        self::assertTrue($later->response()->cache()->isHit(), 'the completed representation is a cache hit');
        self::assertSame(1, $this->transport->dispatched());

        $uncached = $this->client();
        $uncached->concurrently(fn() => $uncached->meta()->health()->get(), fn() => $uncached->meta()->health()->get());
        $again = $uncached->meta()->health()->get();
        self::assertFalse($again->response()->coalesced());
        self::assertSame(2, $this->transport->dispatched(), 'without a cache, a later call is a new request');
    }

    public function test_a_coalesced_failure_reaches_every_waiter_and_leaves_nothing_behind(): void
    {
        $client = $this->client(['/v1/meta/health' => [MockResponse::problem(503, 'temporarily-unavailable', 'Down.')]]);
        $attempt = static function () use ($client): string {
            try {
                $client->meta()->health()->get();

                return 'ok';
            } catch (TemporarilyUnavailableException $e) {
                return $e::class;
            }
        };

        $results = $client->concurrently($attempt, $attempt)->toArray();

        self::assertSame([TemporarilyUnavailableException::class, TemporarilyUnavailableException::class], $results);
        self::assertSame(1, $this->transport->dispatched());
        self::assertSame(0, $client->runtime()->coalescing->outstanding(), 'no poisoned in-flight entry');
        self::assertFalse($client->meta()->health()->get()->isOk(), 'the next call makes its own, successful request');
        self::assertSame(2, $this->transport->dispatched());
    }

    public function test_incompatible_policies_never_join(): void
    {
        $client = $this->client();
        $client->concurrently(
            fn() => $client->meta()->health()->get(),
            fn() => $client->withCache(Cache::revalidate())->meta()->health()->get(),
            fn() => $client->withCache(Cache::bypass())->meta()->health()->get(),
            fn() => $client->withProfile(Profile::background())->meta()->health()->get(),
        );

        self::assertSame(4, $this->transport->dispatched(), 'different cache modes and profiles: separate requests');
    }

    public function test_a_joiner_only_waits_for_a_leader_within_its_own_deadline(): void
    {
        $clock = new FakeClock();
        $short = Deadline::after($clock, 2.0);
        $long = Deadline::after($clock, 10.0);

        self::assertTrue((new Flight('k', $short))->acceptsDeadline($long), 'the leader finishes within the joiner\'s budget');
        self::assertFalse((new Flight('k', $long))->acceptsDeadline($short), 'the leader may outlive the joiner\'s budget');
        self::assertFalse((new Flight('k', Deadline::none($clock)))->acceptsDeadline($short));
        self::assertTrue((new Flight('k', $long))->acceptsDeadline(Deadline::none($clock)), 'an unbounded joiner accepts any leader');
    }

    public function test_quota_is_never_coalesced(): void
    {
        $client = $this->client();
        $client->concurrently(fn() => $client->meta()->quota()->get(), fn() => $client->meta()->quota()->get());

        self::assertSame(2, $this->transport->dispatched(), 'private, no-store: every call asks the server');
    }

    public function test_coalescing_never_crosses_runtimes(): void
    {
        $client = $this->client();
        $other = Furni::client('k', transport: $this->transport, clock: $this->clock, cache: Cache::none());

        $client->concurrently(
            fn() => $client->meta()->health()->get(),
            fn() => $other->meta()->health()->get(),
        );

        self::assertSame(2, $this->transport->dispatched());
        self::assertCount(1, $this->transport->singles, 'the other client\'s call ran on its own, synchronously');
    }

    // ---- failure and cleanup ----

    public function test_fail_fast_stops_scheduling_accounts_work_and_leaves_the_runtime_usable(): void
    {
        $client = $this->client(['/v1/meta/health' => [MockResponse::problem(404, 'not-found', 'No.')]]);
        $cleanedUp = false;

        try {
            $client->concurrently(
                fn() => $client->meta()->health()->get(),
                function () use ($client, &$cleanedUp) {
                    try {
                        $client->hotels()->list();
                        $client->meta()->changelog()->page(limit: 1); // must never be dispatched

                        return 'finished';
                    } finally {
                        $cleanedUp = true;
                    }
                },
            );
            self::fail('expected NotFoundException');
        } catch (NotFoundException) {
        }

        self::assertTrue($cleanedUp, 'the abandoned task was unwound');
        self::assertSame(['/v1/meta/health', '/v1/hotels'], array_map(static fn(string $u): string => (string) parse_url($u, PHP_URL_PATH), $this->transport->all()), 'work already sent settled; nothing new was started');
        self::assertSame(0, $client->runtime()->coalescing->outstanding());

        [$health] = $client->concurrently(fn() => $client->meta()->health()->get());
        self::assertFalse($health->isOk(), 'the runtime is reusable');
    }

    public function test_nested_concurrency_joins_the_running_batch(): void
    {
        $client = $this->client();

        [$pair, $hotels] = $client->concurrently(
            fn() => $client->concurrently(fn() => $client->meta()->health()->get(), fn() => $client->meta()->changelog()->page(limit: 1))->toArray(),
            fn() => $client->hotels()->list(),
        );

        self::assertCount(2, $pair);
        self::assertCount(9, $hotels);
        self::assertCount(1, $this->transport->batches, 'nested tasks shared the batch: no deadlock, no second loop');
        self::assertCount(3, $this->transport->batches[0]);
    }

    public function test_enriched_terminals_inside_tasks_nest_their_relation_work(): void
    {
        $client = $this->client();

        [$a, $b] = $client->concurrently(
            fn() => SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes)->page(limit: 2),
            fn() => $client->hotels()->list(),
        );

        self::assertInstanceOf(\Furni\Results\Page::class, $a);
        $second = $a->toArray()[1];
        self::assertInstanceOf(\Furni\Tests\Support\Synthetic\SyntheticEntry::class, $second);
        self::assertSame('notes for 1', $second->notes->text);
        self::assertCount(9, $b);
        self::assertCount(2, $this->transport->batches, 'roots together, then the relations');
    }

    public function test_code_inside_a_users_own_fiber_is_not_suspended(): void
    {
        $client = $this->client();
        $fiber = new Fiber(static fn() => $client->meta()->health()->get());
        $health = $fiber->start();

        self::assertTrue($fiber->isTerminated(), 'the SDK never suspends a fiber it does not own');
        self::assertNull($health);
        self::assertSame(1, $this->transport->dispatched());
    }

    public function test_accounting_across_coalescing_cache_hits_and_retries(): void
    {
        $profile = Profile::interactive()->with(unavailableRetries: 1, unavailableMaxWait: 5.0);
        $client = $this->client(['/v1/hotels' => [MockResponse::problem(503, 'temporarily-unavailable', 'Preparing.', ['retry_after_s' => 1], ['Retry-After' => '1'])]], $profile, cache: true);
        $client->meta()->health()->get(); // warm the cache

        $batch = $client->concurrently(
            fn() => $client->meta()->health()->get(),   // cache hit
            fn() => $client->hotels()->list(),          // 503, retried
            fn() => $client->hotels()->list(),          // joins the hotels request
        );

        $report = $batch->execution();
        self::assertSame(3, $report->requests);
        self::assertSame(1, $report->cacheHits);
        self::assertSame(1, $report->coalesced);
        self::assertSame(2, $report->network, 'the hotels request and its retry, counted once');
        self::assertSame(1, $report->retries);
        self::assertSame(2, $batch->dispatches(), 'matches the physical dispatches');
        self::assertSame(1, $report->cost, 'the 503 reported no cost; the retry cost 1, charged once');
    }
}
