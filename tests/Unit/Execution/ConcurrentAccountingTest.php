<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Tests\Support\BatchTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\Synthetic\SyntheticWorld;
use PHPUnit\Framework\TestCase;

/**
 * Regression: concurrent execution is recorded at the task boundary, whatever the callbacks return.
 */
final class ConcurrentAccountingTest extends TestCase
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

    // ================= 4. concurrent execution recorded at the task boundary =================

    public function test_scalar_returns_are_still_accounted(): void
    {
        $client = $this->client();

        $batch = $client->concurrently(fn() => count($client->hotels()->list()));

        self::assertSame([9], $batch->toArray());
        self::assertSame(1, $batch->dispatches());
        self::assertSame(1, $batch->execution()->network);
        self::assertSame(7, $batch->execution()->cost);
        self::assertSame(1, $batch->execution()->requests);
    }

    public function test_several_calls_nested_groups_and_caught_failures_are_all_accounted_once(): void
    {
        $client = $this->client(scripted: ['/v1/meta/quota' => [MockResponse::problem(404, 'not-found', 'No.')]]);

        $batch = $client->concurrently(
            function () use ($client): string {
                $client->meta()->health()->get();
                try {
                    $client->meta()->quota()->get();
                } catch (NotFoundException) {
                    // a caught failure is still work that was sent
                }

                return 'done';
            },
            fn() => $client->concurrently(fn() => $client->hotels()->list(), fn() => $client->hotels()->list())->dispatches(),
        );

        $report = $batch->execution();
        self::assertSame(4, $report->requests, 'health, quota (failed), hotels, hotels (coalesced)');
        self::assertSame(3, $report->network, 'three physical dispatches');
        self::assertSame(3, $batch->dispatches());
        self::assertSame(1, $report->coalesced);
        self::assertSame(7, $report->cost, 'the shared hotels request charged once');
    }

    public function test_batch_waves_describe_this_invocation_only(): void
    {
        $client = $this->client();
        $client->concurrently(fn() => $client->hotels()->list(), fn() => $client->meta()->health()->get());
        $client->concurrently(fn() => $client->hotels()->list(), fn() => $client->meta()->health()->get());

        $batch = $client->concurrently(fn() => $client->hotels()->list());
        self::assertSame(1, $batch->execution()->waves);
    }

    // ---- raw() and mixed tasks (second review) ----

    public function test_raw_successes_are_accounted(): void
    {
        $client = $this->client();

        $batch = $client->concurrently(fn() => $client->raw()->get('/hotels'));

        self::assertSame(1, $batch->dispatches());
        self::assertSame(7, $client->runtime()->costs->observedTotal());
        self::assertSame(1, $batch->execution()->requests);
        self::assertSame(1, $batch->execution()->network);
        self::assertSame(7, $batch->execution()->cost);
    }

    public function test_raw_caught_failures_cache_hits_and_coalescing_are_accounted_once(): void
    {
        $client = $this->client(scripted: ['/v1/meta/quota' => [MockResponse::problem(404, 'not-found', 'No.')]], cache: true);
        $client->raw()->get('/hotels'); // outside any task: nothing to record; warms nothing (no-store)
        $client->meta()->changelog()->page(limit: 1); // cacheable: warms the cache

        $batch = $client->concurrently(
            function () use ($client): string {
                try {
                    $client->raw()->get('/meta/quota');
                } catch (NotFoundException) {
                }
                $client->raw()->get('/meta/changelog', ['limit' => 1]); // a fresh cache hit

                return 'raw';
            },
            fn() => $client->raw()->get('/hotels'),
            fn() => count($client->hotels()->list()),                  // typed: joins the raw /hotels request
        );

        $report = $batch->execution();
        self::assertSame(4, $report->requests, 'quota (failed), changelog (hit), hotels (raw), hotels (typed, coalesced)');
        self::assertSame(2, $report->network, 'quota and one /hotels');
        self::assertSame(2, $batch->dispatches());
        self::assertSame(1, $report->cacheHits);
        self::assertSame(1, $report->coalesced);
        self::assertSame(7, $report->cost);
    }

    public function test_typed_calls_are_not_double_recorded(): void
    {
        $client = $this->client();

        $batch = $client->concurrently(fn() => $client->hotels()->list(), fn() => $client->meta()->health()->get());

        self::assertSame(2, $batch->execution()->requests);
        self::assertSame(2, $batch->execution()->network);
    }
}
