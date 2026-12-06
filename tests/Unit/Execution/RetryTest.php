<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Client;
use Furni\Exceptions\QuotaExceededException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\TransportException;
use Furni\Furni;
use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The retry matrix, per profile. Nothing here really sleeps: FakeSleeper records waits and moves
 * the FakeClock.
 */
final class RetryTest extends TestCase
{
    private MockTransport $transport;

    private FakeClock $clock;

    private FakeSleeper $sleeper;

    protected function setUp(): void
    {
        $this->transport = new MockTransport();
        $this->clock = new FakeClock();
        $this->sleeper = new FakeSleeper($this->clock);
    }

    private function client(?Profile $profile = null): Client
    {
        return Furni::client('k', transport: $this->transport, profile: $profile, clock: $this->clock, sleeper: $this->sleeper);
    }

    private static function rateLimited(string $layer, ?int $retryAfter): Response
    {
        return MockResponse::problem(429, 'rate-limit-exceeded', 'Rate limited.', ['layer' => $layer] + ($retryAfter === null ? [] : ['retry_after_s' => $retryAfter]), $retryAfter === null ? [] : ['Retry-After' => (string) $retryAfter]);
    }

    private static function unavailable(int $retryAfter): Response
    {
        return MockResponse::problem(503, 'temporarily-unavailable', 'The dataset is being prepared; try again shortly.', ['retry_after_s' => $retryAfter], ['Retry-After' => (string) $retryAfter]);
    }

    private static function network(): TransportException
    {
        return new TransportException('connection reset', new Request('GET', 'https://placeholder.test'));
    }

    // --- transport failures -------------------------------------------------------------

    public function test_interactive_retries_a_transport_failure_once_with_a_short_backoff(): void
    {
        $this->transport->push(self::network(), MockResponse::envelope(['api' => 'ok']));

        $envelope = $this->client()->runtime()->call('meta.health');

        self::assertSame(2, $this->transport->sentCount());
        self::assertSame(2, $envelope->response->attempts());
        self::assertCount(1, $this->sleeper->sleeps());
        self::assertGreaterThanOrEqual(0.1, $this->sleeper->sleeps()[0]);
        self::assertLessThanOrEqual(0.2, $this->sleeper->sleeps()[0]);
    }

    public function test_interactive_gives_up_after_one_transport_retry(): void
    {
        $this->transport->push(self::network(), self::network(), MockResponse::envelope([]));

        $this->expectException(TransportException::class);
        try {
            $this->client()->runtime()->call('meta.health');
        } finally {
            self::assertSame(2, $this->transport->sentCount());
        }
    }

    public function test_background_backs_off_exponentially(): void
    {
        $this->transport->push(self::network(), self::network(), self::network(), MockResponse::envelope([]));

        $this->client(Profile::background())->runtime()->call('meta.health');

        $sleeps = $this->sleeper->sleeps();
        self::assertCount(3, $sleeps);
        foreach ([0.5, 1.0, 2.0] as $i => $ceiling) {
            self::assertGreaterThanOrEqual($ceiling / 2, $sleeps[$i]);
            self::assertLessThanOrEqual($ceiling, $sleeps[$i]);
        }
    }

    public function test_gateway_errors_count_as_transport_failures(): void
    {
        $this->transport->push(new Response(502, new Headers(['Content-Type' => 'text/html'])), MockResponse::envelope([]));

        $this->client()->runtime()->call('meta.health');

        self::assertSame(2, $this->transport->sentCount());
    }

    // --- 429 ---------------------------------------------------------------------------

    /** @return iterable<string, array{string, int, bool}> */
    public static function interactiveRateLimits(): iterable
    {
        yield 'burst, 1 s' => ['burst', 1, true];
        yield 'ip, 1 s' => ['ip', 1, true];
        yield 'burst, 2 s is too long for a page view' => ['burst', 2, false];
        yield 'daily' => ['daily', 1, false];
        yield 'upstream' => ['upstream', 1, false];
        yield 'streams' => ['streams', 1, false];
    }

    #[DataProvider('interactiveRateLimits')]
    public function test_interactive_rate_limit_boundaries(string $layer, int $retryAfter, bool $retried): void
    {
        $this->transport->push(self::rateLimited($layer, $retryAfter), MockResponse::envelope([]));

        try {
            $this->client()->runtime()->call('furni.categories');
            self::assertTrue($retried, 'should not have been retried');
            self::assertSame([(float) $retryAfter], $this->sleeper->sleeps());
        } catch (RateLimitExceededException $e) {
            self::assertFalse($retried, 'should have been retried');
            self::assertSame([], $this->sleeper->sleeps());
            self::assertSame($layer, $e->layer());
            self::assertSame($retryAfter, $e->retryAfter());
        }
    }

    public function test_background_honours_long_burst_waits_but_never_daily(): void
    {
        $this->transport->push(self::rateLimited('burst', 30), self::rateLimited('burst', 45), MockResponse::envelope([]));
        $this->client(Profile::background())->runtime()->call('furni.categories');
        self::assertSame([30.0, 45.0], $this->sleeper->sleeps());

        $this->transport->push(self::rateLimited('daily', 3600));
        $this->expectException(RateLimitExceededException::class);
        $this->client(Profile::background())->runtime()->call('furni.categories');
    }

    public function test_background_does_not_wait_beyond_its_rate_limit_ceiling(): void
    {
        $this->transport->push(self::rateLimited('burst', 61));

        $this->expectException(RateLimitExceededException::class);
        $this->client(Profile::background())->runtime()->call('furni.categories');
    }

    public function test_quota_exceeded_is_never_retried(): void
    {
        $this->transport->push(MockResponse::problem(429, 'quota-exceeded', 'Storage quota is full.'));

        $this->expectException(QuotaExceededException::class);
        try {
            $this->client(Profile::background())->runtime()->call('furni.categories');
        } finally {
            self::assertSame([], $this->sleeper->sleeps());
        }
    }

    public function test_a_proxy_429_without_a_body(): void
    {
        $proxy = new Response(429, new Headers(['Content-Type' => 'text/html', 'Retry-After' => '1']), '<html>Too Many Requests</html>');
        $this->transport->push($proxy, MockResponse::envelope([]));

        $this->client()->runtime()->call('furni.categories');
        self::assertSame([1.0], $this->sleeper->sleeps());

        // Without Retry-After, interactive may still take one short jittered wait (≤ 1 s).
        $this->transport->push(new Response(429), MockResponse::envelope([]));
        $this->client()->runtime()->call('furni.categories');
        self::assertCount(2, $this->sleeper->sleeps());
        self::assertLessThanOrEqual(1.0, $this->sleeper->sleeps()[1]);
    }

    public function test_retried_429s_still_update_the_rate_picture(): void
    {
        $refusal = MockResponse::problem(429, 'rate-limit-exceeded', 'x', ['layer' => 'burst'], ['Retry-After' => '1', 'RateLimit' => '"burst";r=0;t=1']);
        $ok = MockResponse::envelope([], null, ['RateLimit' => '"burst";r=24;t=1', 'X-RateLimit-Cost' => '1']);
        $this->transport->push($refusal, $ok);
        $client = $this->client();

        $client->runtime()->call('furni.categories');

        self::assertSame(24, $client->rateLimits->layer('burst')?->remaining);
        self::assertSame(1, $client->runtime()->costs->expected('furni.categories'));
    }

    // --- 503 ---------------------------------------------------------------------------

    public function test_interactive_never_waits_for_a_503(): void
    {
        $this->transport->push(self::unavailable(30));

        try {
            $this->client()->runtime()->call('furni.categories');
            self::fail('expected TemporarilyUnavailableException');
        } catch (TemporarilyUnavailableException $e) {
            self::assertSame(30, $e->retryAfter());
            self::assertSame([], $this->sleeper->sleeps());
        }
    }

    public function test_background_honours_a_503_up_to_300_s_at_most_twice(): void
    {
        $this->transport->push(self::unavailable(300), self::unavailable(30), MockResponse::envelope([]));
        $this->client(Profile::background())->runtime()->call('furni.categories');
        self::assertSame([300.0, 30.0], $this->sleeper->sleeps());

        $this->transport->push(self::unavailable(10), self::unavailable(10), self::unavailable(10));
        $this->expectException(TemporarilyUnavailableException::class);
        try {
            $this->client(Profile::background())->runtime()->call('furni.categories');
        } finally {
            self::assertSame(3 + 3, $this->transport->sentCount());
        }
    }

    public function test_background_does_not_wait_beyond_301_s(): void
    {
        $this->transport->push(self::unavailable(301));

        $this->expectException(TemporarilyUnavailableException::class);
        $this->client(Profile::background())->runtime()->call('furni.categories');
    }

    // --- everything else --------------------------------------------------------------

    public function test_other_errors_are_never_retried(): void
    {
        foreach ([[400, 'invalid-parameter'], [401, 'unauthorized'], [404, 'not-found'], [406, 'not-acceptable']] as [$status, $slug]) {
            $this->transport->push(MockResponse::problem($status, $slug));
            try {
                $this->client(Profile::background())->runtime()->call('furni.categories');
            } catch (\Throwable) {
            }
        }

        self::assertSame(4, $this->transport->sentCount());
        self::assertSame([], $this->sleeper->sleeps());
    }

    // --- wall-clock budget -------------------------------------------------------------

    public function test_no_wait_may_end_after_the_wall_budget(): void
    {
        $profile = Profile::background()->with(wallBudget: 50.0);
        $this->transport->push(self::rateLimited('burst', 30), self::rateLimited('burst', 30), MockResponse::envelope([]));

        try {
            $this->client($profile)->runtime()->call('furni.categories');
            self::fail('expected the second 30 s wait to be refused by the 50 s budget');
        } catch (RateLimitExceededException) {
            self::assertSame([30.0], $this->sleeper->sleeps());
            self::assertSame(2, $this->transport->sentCount());
        }
    }

    public function test_the_interactive_budget_is_ten_seconds(): void
    {
        self::assertSame(10.0, Profile::interactive()->wallBudget);
        self::assertNull(Profile::background()->wallBudget);
    }

    public function test_the_profile_timeouts_reach_the_transport(): void
    {
        $this->transport->push(MockResponse::envelope([]), MockResponse::envelope([]));

        $this->client()->runtime()->call('meta.health');
        self::assertSame(3.0, $this->transport->lastRequest()?->connectTimeout);
        self::assertSame(10.0, $this->transport->lastRequest()->timeout);

        $this->client(Profile::background())->runtime()->call('meta.health');
        self::assertSame(30.0, $this->transport->sent()[1]->timeout);
    }

    public function test_explicit_timeouts_override_the_profile(): void
    {
        $this->transport->push(MockResponse::envelope([]));

        Furni::client('k', transport: $this->transport, timeout: 4.5)->runtime()->call('meta.health');

        self::assertSame(4.5, $this->transport->lastRequest()?->timeout);
        self::assertSame(3.0, $this->transport->lastRequest()->connectTimeout);
    }

    public function test_retry_after_as_an_http_date(): void
    {
        $date = $this->clock->now()->modify('+1 second')->format(\Furni\RateLimit\RetryAfter::HTTP_DATE);
        $this->transport->push(
            MockResponse::problem(429, 'rate-limit-exceeded', 'x', ['layer' => 'burst'], ['Retry-After' => $date]),
            MockResponse::envelope([]),
        );

        $this->client()->runtime()->call('furni.categories');

        self::assertSame([1.0], $this->sleeper->sleeps());
    }
}
