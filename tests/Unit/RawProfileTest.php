<?php

declare(strict_types=1);

namespace Furni\Tests\Unit;

use Furni\Client;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * The raw escape hatch honours the context it was taken from: `withProfile(...)->raw()` uses that
 * profile's timeouts and retry behaviour, while sharing the client's runtime.
 */
final class RawProfileTest extends TestCase
{
    private MockTransport $transport;

    private FakeClock $clock;

    private FakeSleeper $sleeper;

    protected function setUp(): void
    {
        $this->transport = new MockTransport();
        // One clock for the client and the sleeper: a simulated wait advances the time the client's
        // deadlines are measured against.
        $this->clock = new FakeClock();
        $this->sleeper = new FakeSleeper($this->clock);
    }

    private function client(?Profile $profile = null): Client
    {
        return Furni::client('k', transport: $this->transport, profile: $profile, clock: $this->clock, sleeper: $this->sleeper);
    }

    private static function unavailable(): \Furni\Http\Response
    {
        return MockResponse::problem(503, 'temporarily-unavailable', 'Preparing.', ['retry_after_s' => 30], ['Retry-After' => '30']);
    }

    public function test_interactive_client_with_a_background_raw_context(): void
    {
        $this->transport->push(self::unavailable(), MockResponse::envelope(['api' => 'ok']));
        $client = $this->client();

        $client->withProfile(Profile::background())->raw()->get('/meta/health');

        self::assertSame([30.0], $this->sleeper->sleeps(), 'background waits for a 503');
        self::assertSame(30.0, $this->transport->sent()[0]->timeout);
        self::assertSame(5.0, $this->transport->sent()[0]->connectTimeout);
        self::assertSame(2, $this->transport->sentCount());
    }

    public function test_background_client_with_an_interactive_raw_context(): void
    {
        $this->transport->push(self::unavailable());
        $client = $this->client(Profile::background());

        try {
            $client->withProfile(Profile::interactive())->raw()->get('/meta/health');
            self::fail('expected TemporarilyUnavailableException');
        } catch (TemporarilyUnavailableException) {
            self::assertSame([], $this->sleeper->sleeps(), 'interactive never waits for a 503');
        }
        self::assertSame(10.0, $this->transport->sent()[0]->timeout);
        self::assertSame(3.0, $this->transport->sent()[0]->connectTimeout);
    }

    public function test_the_client_profile_applies_without_an_override(): void
    {
        $this->transport->push(MockResponse::envelope([]));

        $this->client(Profile::background())->raw()->get('/meta/health');

        self::assertSame(30.0, $this->transport->sent()[0]->timeout);
    }

    public function test_the_runtime_is_shared(): void
    {
        $this->transport->push(MockResponse::envelope([], null, ['RateLimit' => '"burst";r=7;t=1']));
        $client = $this->client();

        $client->withProfile(Profile::background())->raw()->get('/meta/health');

        self::assertSame(7, $client->rateLimits->layer('burst')?->remaining, 'the override context shares rate-limit state');
    }

    public function test_a_raw_contexts_waits_count_against_its_wall_budget(): void
    {
        // Two 30 s waits would fit a 40 s budget only if waiting did not advance the client's clock.
        $this->transport->push(self::unavailable(), self::unavailable(), MockResponse::envelope([]));
        $profile = Profile::background()->with(wallBudget: 40.0, unavailableRetries: 5, unavailableMaxWait: 60.0);

        try {
            $this->client()->withProfile($profile)->raw()->get('/meta/health');
            self::fail('expected TemporarilyUnavailableException');
        } catch (TemporarilyUnavailableException) {
            self::assertSame([30.0], $this->sleeper->sleeps(), 'the second wait would overrun the budget');
            self::assertSame(2, $this->transport->sentCount());
        }
    }
}
