<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Client;
use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\DeadlineExceededException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Exceptions\TransportException;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Support\Deadline;
use Furni\Support\Sleeper;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * The terminal wall budget is enforced before every attempt, not only before retry waits: no
 * dispatch after exhaustion, timeouts capped to what is left, explicit overrides included.
 */
final class WallBudgetTest extends TestCase
{
    private MockTransport $transport;

    private FakeClock $clock;

    protected function setUp(): void
    {
        $this->transport = new MockTransport();
        $this->clock = new FakeClock();
    }

    private function client(?Profile $profile = null, ?float $timeout = null, ?Sleeper $sleeper = null): Client
    {
        return Furni::client('k', transport: $this->transport, profile: $profile, timeout: $timeout, clock: $this->clock, sleeper: $sleeper ?? new FakeSleeper($this->clock));
    }

    /** A response that takes `$seconds` of (fake) wall time to arrive. */
    private function slow(float $seconds, Response $response): callable
    {
        return function (Request $r) use ($seconds, $response): Response {
            $this->clock->advance($seconds);

            return $response;
        };
    }

    public function test_an_exhausted_budget_dispatches_nothing(): void
    {
        $client = $this->client();
        $deadline = Deadline::after($this->clock, 1.0);
        $this->clock->advance(1.0);

        try {
            $client->runtime()->call('meta.health', deadline: $deadline);
            self::fail('expected DeadlineExceededException');
        } catch (DeadlineExceededException $e) {
            self::assertSame(0, $e->attempts());
            self::assertNull($e->lastResponse());
            self::assertSame(1.0, $e->budgetSeconds());
            self::assertStringContainsString('no request was sent', $e->getMessage());
        }
        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_less_than_a_millisecond_left_counts_as_exhausted(): void
    {
        // Zero or sub-millisecond timeouts would mean "no timeout at all" to curl; never send them.
        $client = $this->client();
        $deadline = Deadline::after($this->clock, 1.0);
        $this->clock->advance(0.9995);

        $this->expectException(DeadlineExceededException::class);
        $client->runtime()->call('meta.health', deadline: $deadline);
    }

    public function test_timeouts_are_capped_to_the_remaining_budget(): void
    {
        $this->transport->push(MockResponse::envelope([]));
        $client = $this->client();
        $deadline = Deadline::after($this->clock, 10.0);
        $this->clock->advance(8.0);

        $client->runtime()->call('meta.health', deadline: $deadline);

        $sent = $this->transport->sent()[0];
        self::assertEqualsWithDelta(2.0, $sent->timeout, 1e-9);
        self::assertEqualsWithDelta(2.0, $sent->connectTimeout, 1e-9);
    }

    public function test_explicit_timeout_overrides_cannot_bypass_the_budget(): void
    {
        $this->transport->push(MockResponse::envelope([]));

        $this->client(timeout: 30.0)->runtime()->call('meta.health');

        self::assertSame(10.0, $this->transport->lastRequest()?->timeout, 'the interactive wall budget is 10 s');
        self::assertSame(3.0, $this->transport->lastRequest()->connectTimeout);
    }

    public function test_unbounded_profiles_keep_their_timeouts(): void
    {
        $this->transport->push(MockResponse::envelope([]));

        $this->client(Profile::background(), timeout: 45.0)->runtime()->call('meta.health');

        self::assertSame(45.0, $this->transport->lastRequest()?->timeout);
        self::assertSame(5.0, $this->transport->lastRequest()->connectTimeout);
    }

    public function test_a_retry_leaves_the_second_attempt_only_the_time_that_is_left(): void
    {
        $rateLimited = MockResponse::problem(429, 'rate-limit-exceeded', 'x', ['layer' => 'burst'], ['Retry-After' => '1']);
        $this->transport->push($this->slow(8.9, $rateLimited), MockResponse::envelope([]));

        $this->client()->runtime()->call('furni.categories');

        self::assertSame(2, $this->transport->sentCount());
        self::assertEqualsWithDelta(0.1, $this->transport->sent()[1]->timeout, 1e-6);
        self::assertEqualsWithDelta(0.1, $this->transport->sent()[1]->connectTimeout, 1e-6);
    }

    public function test_a_wait_that_does_not_leave_room_for_an_attempt_is_not_taken(): void
    {
        $rateLimited = MockResponse::problem(429, 'rate-limit-exceeded', 'x', ['layer' => 'burst'], ['Retry-After' => '1']);
        $this->transport->push($this->slow(8.98, $rateLimited));

        // 1.02 s left: the 1 s wait would leave only 0.02 s, too little for an attempt. The server's
        // own answer surfaces instead of a generic budget error.
        $this->expectException(RateLimitExceededException::class);
        $this->client()->runtime()->call('furni.categories');
    }

    public function test_exhaustion_between_attempts_is_a_deadline_error_with_the_last_answer(): void
    {
        // The OS over-sleeps: after the permitted wait, nothing is left for the second attempt.
        $overSleeper = new class ($this->clock) implements Sleeper {
            public function __construct(private readonly FakeClock $clock) {}

            public function sleep(float $seconds): void
            {
                $this->clock->advance($seconds + 60.0);
            }
        };
        $rateLimited = MockResponse::problem(429, 'rate-limit-exceeded', 'x', ['layer' => 'burst'], ['Retry-After' => '1']);
        $this->transport->push($this->slow(2.0, $rateLimited), MockResponse::envelope([]));

        try {
            $this->client(sleeper: $overSleeper)->runtime()->call('furni.categories');
            self::fail('expected DeadlineExceededException');
        } catch (DeadlineExceededException $e) {
            self::assertSame(1, $e->attempts());
            self::assertSame(429, $e->lastResponse()?->status());
            self::assertSame(MockResponse::REQUEST_ID, $e->lastResponse()->requestId());
        }
        self::assertSame(1, $this->transport->sentCount(), 'nothing is dispatched after exhaustion');
    }

    public function test_exhaustion_after_a_transport_failure_keeps_the_failure(): void
    {
        $overSleeper = new class ($this->clock) implements Sleeper {
            public function __construct(private readonly FakeClock $clock) {}

            public function sleep(float $seconds): void
            {
                $this->clock->advance(60.0);
            }
        };
        $this->transport->push(new TransportException('reset', new Request('GET', 'https://x.test')), MockResponse::envelope([]));

        try {
            $this->client(sleeper: $overSleeper)->runtime()->call('meta.health');
            self::fail('expected DeadlineExceededException');
        } catch (DeadlineExceededException $e) {
            self::assertSame(1, $e->attempts());
            self::assertStringContainsString('reset', (string) $e->lastFailure()?->getMessage());
        }
        self::assertSame(1, $this->transport->sentCount());
    }

    public function test_a_zero_wall_budget_is_rejected(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('null for unbounded');
        Profile::interactive()->with(wallBudget: 0.0);
    }
}
