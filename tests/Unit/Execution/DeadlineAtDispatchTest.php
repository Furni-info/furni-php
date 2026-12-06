<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Exceptions\DeadlineExceededException;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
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
 * Regression: deadlines are enforced at actual dispatch: after scheduler waits, pacing and queueing behind maxInFlight.
 */
final class DeadlineAtDispatchTest extends TestCase
{
    private BatchTransport $transport;

    private FakeClock $clock;

    /** @var array<string, float> path => seconds the server takes to answer */
    private array $slow = [];

    /** @param array<string, list<Response>> $scripted */
    private function client(?Profile $profile = null, array $scripted = [], bool $cache = false): Client
    {
        $this->clock = new FakeClock();
        $world = SyntheticWorld::entries(5);
        $this->transport = new BatchTransport(function (Request $r) use (&$scripted, $world): Response {
            $path = (string) parse_url($r->url, PHP_URL_PATH);
            if (isset($this->slow[$path])) {
                $this->clock->advance($this->slow[$path]);
            }
            if (isset($scripted[$path]) && $scripted[$path] !== []) {
                return array_shift($scripted[$path]);
            }

            return match ($path) {
                '/v1/meta/health' => MockResponse::json(200, Fixtures::json('meta.health.json'), ['Cache-Control' => 'no-store']),
                '/v1/hotels' => MockResponse::json(200, Fixtures::json('hotels.json'), ['Cache-Control' => 'no-store', 'X-RateLimit-Cost' => '7', 'RateLimit-Policy' => '"burst";q=100;w=10', 'RateLimit' => '"burst";r=55;t=10']),
                default => $world($r),
            };
        });
        $this->transport->clock = $this->clock;

        return Furni::client('k', transport: $this->transport, clock: $this->clock, sleeper: new FakeSleeper($this->clock), profile: $profile, cache: $cache ? Cache::memory() : Cache::none());
    }

    // ================= 1. deadlines at actual dispatch =================

    public function test_a_request_queued_behind_max_in_flight_never_dispatches_after_its_deadline(): void
    {
        $this->slow = ['/v1/meta/health' => 2.0];
        $client = $this->client(Profile::interactive()->with(maxInFlight: 1, wallBudget: 1.0, transportRetries: 0));

        try {
            $client->concurrently(
                fn() => $client->meta()->health()->get(),          // takes 2 s: its own budget is 1 s, but it was sent in time
                fn() => $client->meta()->changelog()->page(limit: 1), // queued for the only slot, its 1 s budget passes meanwhile
            );
            self::fail('expected DeadlineExceededException');
        } catch (DeadlineExceededException $e) {
            self::assertSame(0, $e->attempts(), 'nothing was attempted after the budget ran out');
        }

        $paths = array_map(static fn(array $d): string => (string) parse_url($d['request']->url, PHP_URL_PATH), $this->transport->dispatchedRequests);
        self::assertSame(['/v1/meta/health'], $paths, 'the expired request never reached the transport');
    }

    public function test_a_delayed_request_gets_timeouts_shrunk_to_its_remaining_budget(): void
    {
        $this->slow = ['/v1/meta/health' => 2.0];
        $client = $this->client(Profile::interactive()->with(maxInFlight: 1, wallBudget: 3.0, transportRetries: 0));

        $client->concurrently(
            fn() => $client->meta()->health()->get(),
            fn() => $client->meta()->changelog()->page(limit: 1),
        );

        self::assertCount(2, $this->transport->dispatchedRequests);
        $second = $this->transport->dispatchedRequests[1];
        self::assertSame(2.0, $second['at'], 'it waited two seconds for a slot');
        self::assertLessThanOrEqual(1.0, $second['request']->timeout, 'request timeout capped to the 1 s left');
        self::assertLessThanOrEqual(1.0, $second['request']->connectTimeout);
        foreach ($this->transport->limits as $i => $limit) {
            self::assertLessThanOrEqual(1, count($this->transport->batches[$i]), 'no request waits for a slot inside the transport');
        }
    }

    public function test_every_dispatch_happens_within_its_operations_budget(): void
    {
        // Paced relation requests of one operation with a 1 s budget: nothing may go out after it.
        $client = $this->client(Profile::background()->with(wallBudget: 1.0));
        $client->runtime()->rateLimits->observe(\Furni\RateLimit\RateLimitSnapshot::fromHeaders(new \Furni\Http\Headers(['RateLimit-Policy' => '"burst";q=1;w=1', 'RateLimit' => '"burst";r=0;t=1']), $this->clock->now()));

        try {
            SyntheticEnrichedQuery::on($client, keyedNotes: true)->with(SyntheticData::Notes)->page(limit: 4);
        } catch (DeadlineExceededException) {
            // expected when the budget cannot cover all requests
        }

        foreach ($this->transport->dispatchedRequests as $d) {
            self::assertLessThan(1.0, $d['at'], 'dispatched before the deadline');
            if ($d['request']->timeout !== null) {
                self::assertLessThanOrEqual(1.0 - $d['at'] + 1e-9, $d['request']->timeout, 'timeout within the remaining budget');
            }
        }
    }
}
