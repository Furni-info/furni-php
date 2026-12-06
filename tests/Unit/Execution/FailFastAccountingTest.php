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
 * Regression: fail-fast never loses work already sent: settled sibling responses are fully processed, and a cancelled sibling starts nothing new.
 */
final class FailFastAccountingTest extends TestCase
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

    // ================= 2. settled work accounted before fail-fast =================

    public function test_a_settled_sibling_response_is_accounted_before_cancellation(): void
    {
        $client = $this->client(scripted: ['/v1/meta/health' => [MockResponse::problem(404, 'not-found', 'No.')]]);

        try {
            $client->concurrently(
                fn() => $client->meta()->health()->get(),  // fails
                fn() => $client->hotels()->list(),         // succeeded in the same batch, cost 7
            );
            self::fail('expected NotFoundException');
        } catch (NotFoundException) {
        }

        $costs = $client->runtime()->costs;
        self::assertSame(2, $this->transport->dispatched());
        self::assertSame(7, $costs->observedTotal(), 'the dispatched sibling\'s cost was observed');
        self::assertSame(7, $costs->expected('hotels.index'), 'and learned');
        self::assertSame(55, $client->rateLimits->layer('burst')?->remaining, 'its rate-limit headers were observed');

        self::assertCount(9, $client->concurrently(fn() => $client->hotels()->list())[0], 'the runtime is reusable');
    }

    public function test_a_cancelled_sibling_cannot_schedule_retries_or_continuations(): void
    {
        $profile = Profile::interactive()->with(unavailableRetries: 3, unavailableMaxWait: 5.0);
        $client = $this->client($profile, [
            '/v1/meta/health' => [MockResponse::problem(404, 'not-found', 'No.')],
            '/v1/hotels' => [MockResponse::problem(503, 'temporarily-unavailable', 'Wait.', ['retry_after_s' => 1], ['Retry-After' => '1'])],
        ]);

        try {
            $client->concurrently(
                fn() => $client->meta()->health()->get(),
                fn() => [$client->hotels()->list(), $client->meta()->changelog()->page(limit: 1)],
            );
            self::fail('expected NotFoundException');
        } catch (NotFoundException) {
        }

        self::assertSame(2, $this->transport->dispatched(), 'no retry of the 503 and no follow-up request after fail-fast');
        self::assertSame(0, $client->runtime()->coalescing->outstanding());
    }
}
