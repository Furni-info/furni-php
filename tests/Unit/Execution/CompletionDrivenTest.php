<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Exceptions\DeadlineExceededException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Tests\Support\AsyncFakeTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\Synthetic\SyntheticData;
use Furni\Tests\Support\Synthetic\SyntheticEnrichedQuery;
use Furni\Tests\Support\Synthetic\SyntheticWorld;
use PHPUnit\Framework\TestCase;

/**
 * Regression: with an asynchronous transport every task resumes the moment its own
 * response arrives, freed slots are used at once, and waiting requests fail at their own deadline.
 * Deterministic: requests complete after scripted delays on a FakeClock.
 */
final class CompletionDrivenTest extends TestCase
{
    private AsyncFakeTransport $transport;

    private FakeClock $clock;

    /** @var array<string, float> path => seconds to answer */
    private array $delays = [];

    /** @var array<string, list<Response>> path => responses served before the defaults */
    private array $scripted = [];

    /** @param array<string, list<Response>> $scripted */
    private function client(?Profile $profile = null, array $scripted = []): Client
    {
        $this->clock = new FakeClock();
        $this->scripted = $scripted;
        $world = SyntheticWorld::entries(5);
        $this->transport = new AsyncFakeTransport(function (Request $r) use ($world): array {
            $path = (string) parse_url($r->url, PHP_URL_PATH);
            $delay = $this->delays[$path] ?? 0.1;
            $next = isset($this->scripted[$path]) ? array_shift($this->scripted[$path]) : null;
            if ($next !== null) {
                return [$next, $delay];
            }

            return [match ($path) {
                '/v1/meta/health' => MockResponse::json(200, Fixtures::json('meta.health.json'), ['Cache-Control' => 'no-store']),
                '/v1/hotels' => MockResponse::json(200, Fixtures::json('hotels.json'), ['Cache-Control' => 'no-store', 'X-RateLimit-Cost' => '7']),
                default => $world->__invoke($r),
            }, $delay];
        }, $this->clock);

        return Furni::client('k', transport: $this->transport, clock: $this->clock, sleeper: new FakeSleeper($this->clock), profile: $profile ?? Profile::interactive()->with(transportRetries: 0), cache: Cache::none());
    }

    public function test_a_fast_short_budget_task_resumes_before_a_slow_one_finishes(): void
    {
        $this->delays = ['/v1/meta/changelog' => 5.0, '/v1/meta/health' => 0.1];
        $client = $this->client();
        $short = $client->withProfile(Profile::interactive()->with(wallBudget: 1.0, transportRetries: 0));
        $long = $client->withProfile(Profile::background()->with(wallBudget: 10.0, transportRetries: 0));

        [$fast, $slow] = $client->concurrently(
            function () use ($short): float {
                $short->meta()->health()->get();

                return $this->clock->monotonic();          // when this terminal returned
            },
            function () use ($long): float {
                $long->meta()->changelog()->page(limit: 1);

                return $this->clock->monotonic();
            },
        );

        self::assertEqualsWithDelta(0.1, $fast, 1e-6, 'the fast task resumed when its own response arrived');
        self::assertEqualsWithDelta(5.0, $slow, 1e-6);
        self::assertLessThan(1.0, $fast, 'within its own 1 s budget');
    }

    public function test_a_freed_slot_is_used_while_unrelated_work_is_outstanding(): void
    {
        $this->delays = ['/v1/meta/changelog' => 5.0];
        $client = $this->client(Profile::interactive()->with(maxInFlight: 2, transportRetries: 0, wallBudget: 30.0));

        $client->concurrently(
            fn() => $client->meta()->changelog()->page(limit: 1),                 // slow, holds one slot
            fn() => [$client->meta()->health()->get(), $client->hotels()->list()], // fast, then a follow-up
            fn() => $client->raw()->get('/synthetic/1/notes'),                    // queued at t=0
        );

        self::assertSame([0.0], $this->transport->startedAt('/v1/meta/changelog'));
        self::assertSame([0.0], $this->transport->startedAt('/v1/meta/health'));
        self::assertEqualsWithDelta(0.1, $this->transport->startedAt('/v1/synthetic/1/notes')[0], 1e-6, 'queued work took the freed slot at once');
        self::assertEqualsWithDelta(0.2, $this->transport->startedAt('/v1/hotels')[0], 1e-6, 'the follow-up did not wait for the slow request');
        self::assertSame(2, $this->transport->maxConcurrent, 'never more than maxInFlight in flight');
    }

    public function test_a_queued_request_fails_at_its_own_deadline_and_never_dispatches(): void
    {
        $this->delays = ['/v1/meta/changelog' => 5.0];
        $client = $this->client(Profile::interactive()->with(maxInFlight: 1, transportRetries: 0, wallBudget: 10.0));
        $short = $client->withProfile(Profile::interactive()->with(maxInFlight: 1, transportRetries: 0, wallBudget: 1.0));

        [, $failedAt] = $client->concurrently(
            fn() => $client->meta()->changelog()->page(limit: 1),
            function () use ($short): float {
                try {
                    $short->meta()->health()->get();

                    return -1.0;
                } catch (DeadlineExceededException) {
                    return $this->clock->monotonic();
                }
            },
        );

        self::assertEqualsWithDelta(1.0, $failedAt, 0.01, 'it failed at its deadline, not when the slot freed at t=5');
        self::assertSame([], $this->transport->startedAt('/v1/meta/health'), 'never dispatched');
    }

    public function test_paced_requests_never_dispatch_after_their_deadline(): void
    {
        $client = $this->client(Profile::background()->with(wallBudget: 1.0));
        $client->runtime()->rateLimits->observe(\Furni\RateLimit\RateLimitSnapshot::fromHeaders(new \Furni\Http\Headers(['RateLimit-Policy' => '"burst";q=1;w=1', 'RateLimit' => '"burst";r=0;t=1']), $this->clock->now()));

        try {
            SyntheticEnrichedQuery::on($client, keyedNotes: true)->with(SyntheticData::Notes)->page(limit: 4);
        } catch (DeadlineExceededException) {
        }

        foreach ($this->transport->starts as $start) {
            self::assertLessThan(1.0, $start['at']);
            if ($start['timeout'] !== null) {
                self::assertLessThanOrEqual(1.0 - $start['at'] + 1e-9, $start['timeout']);
            }
        }
    }

    public function test_fail_fast_accounts_in_flight_work_and_the_runtime_is_reusable(): void
    {
        $this->delays = ['/v1/hotels' => 2.0, '/v1/meta/health' => 0.1];
        $client = $this->client(scripted: ['/v1/meta/health' => [MockResponse::problem(404, 'not-found', 'No.')]]);

        try {
            $client->concurrently(
                fn() => $client->meta()->health()->get(),                                   // fails at t=0.1
                fn() => [$client->hotels()->list(), $client->meta()->changelog()->page(limit: 1)], // in flight until t=2
            );
            self::fail('expected NotFoundException');
        } catch (NotFoundException) {
        }

        self::assertSame(7, $client->runtime()->costs->observedTotal(), 'the in-flight sibling\'s response was processed');
        self::assertSame([], $this->transport->startedAt('/v1/meta/changelog'), 'and it started nothing new');
        self::assertSame(0, $client->runtime()->coalescing->outstanding());
        self::assertCount(9, $client->concurrently(fn() => $client->hotels()->list())[0]);
    }

    public function test_coalescing_and_accounting_in_completion_mode(): void
    {
        $client = $this->client();

        $batch = $client->concurrently(fn() => $client->hotels()->list(), fn() => count($client->hotels()->list()));

        self::assertCount(1, $this->transport->starts);
        self::assertSame([2, 1, 1, 7], [$batch->execution()->requests, $batch->execution()->network, $batch->execution()->coalesced, $batch->execution()->cost]);
        self::assertSame(0, $client->runtime()->coalescing->outstanding());
    }
}
