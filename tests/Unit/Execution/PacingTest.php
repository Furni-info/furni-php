<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use DateTimeImmutable;
use Furni\Cache\Cache;
use Furni\Client;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\RateLimit\BudgetPacer;
use Furni\RateLimit\RateLimitLayer;
use Furni\RateLimit\RateLimitSnapshot;
use Furni\RateLimit\RateLimitState;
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
 * Budget pacing of concurrent work: learned costs, reservations for requests in flight, the
 * profile's allowance, deadlines, and the layers that are never paced.
 */
final class PacingTest extends TestCase
{
    private BatchTransport $transport;

    private FakeClock $clock;

    private FakeSleeper $sleeper;

    /** A server-side burst bucket: capacity 10, refill 1/s, starting with $initial tokens. */
    private float $tokens = 0.0;

    private float $last = 0.0;

    /**
     * @param array<string, string> $extraHeaders
     */
    private function client(Profile $profile, int $initial = 2, int $cost = 1, array $extraHeaders = []): Client
    {
        $this->clock = new FakeClock();
        $this->sleeper = new FakeSleeper($this->clock);
        $this->tokens = (float) $initial;
        $this->last = 0.0;
        $world = SyntheticWorld::entries(10);
        $this->transport = new BatchTransport(function (Request $r) use ($world, $cost, $extraHeaders): Response {
            $now = $this->clock->monotonic();
            $this->tokens = min(10.0, $this->tokens + ($now - $this->last) * 1.0);
            $this->last = $now;
            $path = (string) parse_url($r->url, PHP_URL_PATH);
            if ($path === '/v1/meta/quota') {
                // The seed call: tells the client the policy and the current budget.
                return MockResponse::json(200, Fixtures::json('meta.quota.json'), ['RateLimit-Policy' => '"burst";q=10;w=10', 'RateLimit' => sprintf('"burst";r=%d;t=10', (int) floor($this->tokens)), 'X-RateLimit-Cost' => '0', ...$extraHeaders]);
            }
            $response = $world($r);
            if (! str_contains($path, '/synthetic/')) {
                return $response;
            }
            $this->tokens -= $cost;

            return new Response($response->status, $response->headers
                ->with('RateLimit-Policy', '"burst";q=10;w=10')
                ->with('RateLimit', sprintf('"burst";r=%d;t=10', max(0, (int) floor($this->tokens))))
                ->with('X-RateLimit-Cost', (string) $cost), $response->body);
        });

        $client = Furni::client('k', transport: $this->transport, clock: $this->clock, sleeper: $this->sleeper, profile: $profile, cache: Cache::none());
        $client->meta()->quota()->get();

        return $client;
    }

    private function enrich(Client $client, int $entries): void
    {
        SyntheticEnrichedQuery::on($client, keyedNotes: true)->with(SyntheticData::Notes)->page(limit: $entries);
    }

    /** @return list<int> batch sizes */
    private function batchSizes(): array
    {
        return array_map('count', $this->transport->batches);
    }

    public function test_competing_requests_are_spread_to_fit_the_burst_budget(): void
    {
        $this->enrich($this->client(Profile::background(), initial: 2), 4);

        self::assertSame([2, 1, 1], $this->batchSizes(), 'two fit now; the rest wait for the refill, one each');
        self::assertSame([1.0, 1.0], $this->sleeper->sleeps());
    }

    public function test_requests_in_flight_reserve_their_cost(): void
    {
        $state = new RateLimitState();
        $clock = new FakeClock();
        $state->observe(RateLimitSnapshot::fromHeaders(new \Furni\Http\Headers(['RateLimit-Policy' => '"burst";q=10;w=10', 'RateLimit' => '"burst";r=3;t=10']), $clock->now()));
        $pacer = new BudgetPacer($state, $clock);

        self::assertSame(0.0, $pacer->delayFor(3));
        $pacer->reserve(3);
        self::assertSame(1.0, $pacer->delayFor(1), 'the budget is held by requests in flight');
        $pacer->release(3);
        self::assertSame(0.0, $pacer->delayFor(1));
    }

    public function test_learned_costs_are_paced_by_weight(): void
    {
        // Each note costs 3; the first response teaches the ledger that.
        $client = $this->client(Profile::background(), initial: 10, cost: 3);
        $this->enrich($client, 1);
        self::assertSame(3, $client->runtime()->costs->expected('synthetic.keyed'));

        $this->transport->batches = [];
        $this->enrich($client, 3);
        self::assertSame([2, 1], $this->batchSizes(), '7 left: two notes of 3 fit, the third waits');
    }

    public function test_interactive_pacing_stops_after_its_allowance_and_lets_the_server_decide(): void
    {
        $this->enrich($this->client(Profile::interactive(), initial: 1), 6);

        self::assertSame(2.0, array_sum($this->sleeper->sleeps()), 'at most 2 s of pacing for the operation');
        self::assertSame(6, array_sum($this->batchSizes()), 'every request was still sent');
        self::assertGreaterThan(1, end($this->transport->batches) === false ? 0 : count(end($this->transport->batches)), 'the remainder went together once the allowance was spent');
    }

    public function test_background_paces_as_long_as_the_budget_requires(): void
    {
        $this->enrich($this->client(Profile::background(), initial: 0), 4);

        self::assertSame([1, 1, 1, 1], $this->batchSizes());
        self::assertSame(4.0, array_sum($this->sleeper->sleeps()));
    }

    public function test_pacing_never_runs_past_the_deadline(): void
    {
        $this->enrich($this->client(Profile::background()->with(wallBudget: 1.5), initial: 0), 3);

        self::assertLessThanOrEqual(1.5, array_sum($this->sleeper->sleeps()));
        self::assertSame(3, array_sum($this->batchSizes()));
    }

    public function test_daily_exhaustion_is_never_waited_for(): void
    {
        // Only the burst layer is paced: a daily layer at 0 is the server's answer, not a wait.
        $client = $this->client(Profile::background(), initial: 10, extraHeaders: ['X-Unused' => '1']);
        $client->runtime()->rateLimits->observe(RateLimitSnapshot::fromHeaders(new \Furni\Http\Headers(['RateLimit-Policy' => '"daily";q=100;w=86400', 'RateLimit' => '"daily";r=0;t=3600']), $this->clock->now()));
        $this->enrich($client, 3);

        self::assertSame([3], $this->batchSizes());
        self::assertSame([], $this->sleeper->sleeps());
    }

    public function test_keyless_requests_are_never_paced(): void
    {
        $client = $this->client(Profile::background(), initial: 0);
        SyntheticEnrichedQuery::on($client)->with(SyntheticData::Notes)->page(limit: 4); // keyless notes

        self::assertSame([4], $this->batchSizes());
        self::assertSame([], $this->sleeper->sleeps());
    }

    public function test_without_any_observation_nothing_is_paced(): void
    {
        $clock = new FakeClock();
        $world = SyntheticWorld::entries(5);
        $transport = new BatchTransport(static fn(Request $r): Response => $world($r));
        $client = Furni::client('k', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::background(), cache: Cache::none());
        SyntheticEnrichedQuery::on($client, keyedNotes: true)->with(SyntheticData::Notes)->page(limit: 4);

        self::assertSame([4], array_map('count', $transport->batches));
    }

    public function test_out_of_order_observations_never_manufacture_budget(): void
    {
        $t0 = new DateTimeImmutable('2026-09-17T10:00:00Z');
        $t1 = new DateTimeImmutable('2026-09-17T10:00:01Z');
        $current = new RateLimitLayer('burst', 10, 10, 2, 10, $t1, [], $t1);

        $late = $current->mergedWith(new RateLimitLayer('burst', 10, 10, 8, 10, $t1->modify('+1 second') ?: $t1, [], $t0));
        self::assertSame(2, $late->remaining, 'dispatched earlier, answered later: it may only lower the estimate');

        $lower = $current->mergedWith(new RateLimitLayer('burst', 10, 10, 1, 10, $t1, [], $t0));
        self::assertSame(1, $lower->remaining);

        $newer = $current->mergedWith(new RateLimitLayer('burst', 10, 10, 8, 10, $t1, [], $t1->modify('+1 second') ?: $t1));
        self::assertSame(8, $newer->remaining, 'a genuinely newer observation wins');
    }
}
