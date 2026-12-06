<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Events;

use Furni\Cache\CacheStatus;
use Furni\Client;
use Furni\Diagnostics\RepeatDetector;
use Furni\Diagnostics\RepeatedRequests;
use Furni\Events\Event;
use Furni\Events\RepeatedRequestDetected;
use Furni\Exceptions\ConfigurationException;
use Furni\Execution\ExecutionStep;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

/**
 * The opt-in repeated-request warning: more than `threshold` dispatched, uncacheable logical
 * requests for one key within the window. Warning only; bounded; off by default.
 */
final class RepeatedRequestsTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures';

    private FakeClock $clock;

    /** @var list<RepeatedRequestDetected> */
    private array $warnings = [];

    private function client(?RepeatedRequests $settings = new RepeatedRequests(), ?MockTransport $transport = null, ?RecordingLogger $logger = null): Client
    {
        $this->clock = new FakeClock();
        $client = Furni::client('test-key', transport: $transport ?? MockTransport::fixtures(self::FIXTURES), clock: $this->clock, sleeper: new FakeSleeper($this->clock), logger: $logger, repeatedRequests: $settings);
        $client->events()->listen(function (Event $e): void {
            if ($e instanceof RepeatedRequestDetected) {
                $this->warnings[] = $e;
            }
        });

        return $client;
    }

    public function test_more_than_ten_in_one_second_warns_once_naming_the_call_site(): void
    {
        $client = $this->client();

        for ($i = 1; $i <= 10; $i++) {
            $client->meta()->quota()->get();
            $this->clock->advance(0.05);
        }
        self::assertSame([], $this->warnings, 'ten is not more than ten');

        $line = __LINE__ + 1;
        $client->meta()->quota()->get();
        self::assertCount(1, $this->warnings);
        $warning = $this->warnings[0];
        self::assertInstanceOf(RepeatedRequestDetected::class, $warning);
        self::assertSame(11, $warning->count);
        self::assertSame(10, $warning->threshold);
        self::assertSame('meta.quota', $warning->operation);
        self::assertSame(__FILE__.':'.$line, $warning->callSite, 'the first frame outside the SDK');

        for ($i = 0; $i < 30; $i++) {
            $client->meta()->quota()->get();
        }
        self::assertCount(1, $this->warnings, 'then that key stays quiet');
    }

    public function test_the_window_slides(): void
    {
        $client = $this->client();

        for ($i = 0; $i < 40; $i++) {
            $client->meta()->quota()->get();
            $this->clock->advance(0.11); // under 10 per second: never more than 10 in any 1 s window
        }

        self::assertSame([], $this->warnings);
    }

    public function test_the_key_warns_again_after_its_quiet_period(): void
    {
        $client = $this->client(new RepeatedRequests(threshold: 2, quietSeconds: 5));
        $burst = static function () use ($client): void {
            for ($i = 0; $i < 3; $i++) {
                $client->meta()->quota()->get();
            }
        };

        $burst();
        $this->clock->advance(4);
        $burst();
        self::assertCount(1, $this->warnings);
        $this->clock->advance(2);
        $burst();
        self::assertCount(2, $this->warnings);
    }

    public function test_repeated_404_lookups_count(): void
    {
        $client = $this->client(new RepeatedRequests(threshold: 3));

        for ($i = 0; $i < 4; $i++) {
            self::assertNull($client->furni()->find('no_such_item'));
        }

        self::assertCount(1, $this->warnings);
        self::assertSame('furni.show', $this->warnings[0]->operation);
    }

    public function test_cacheable_data_never_counts(): void
    {
        $client = $this->client(new RepeatedRequests(threshold: 1));

        for ($i = 0; $i < 20; $i++) {
            $client->furni()->get('throne'); // one miss, then hits
        }

        self::assertSame([], $this->warnings);
    }

    public function test_retries_alone_never_count(): void
    {
        // One logical request that takes three attempts (background profile: two 503 retries).
        $transport = new MockTransport();
        $transport->push(
            MockResponse::problem(503, 'temporarily-unavailable', 'x'),
            MockResponse::problem(503, 'temporarily-unavailable', 'x'),
            MockResponse::envelope(Fixtures::data('meta.quota')),
        );
        $client = $this->client(new RepeatedRequests(threshold: 1), $transport);

        $client->withProfile(\Furni\Profile::background())->meta()->quota()->get();

        self::assertSame(3, $transport->sentCount());
        self::assertSame([], $this->warnings, 'three attempts are one logical request');
    }

    public function test_distinct_keys_are_counted_separately(): void
    {
        $client = $this->client(new RepeatedRequests(threshold: 2));

        foreach (['a', 'b', 'c', 'a', 'b', 'c'] as $cn) {
            $client->furni()->find("missing_{$cn}");
        }

        self::assertSame([], $this->warnings);
    }

    public function test_it_is_off_by_default(): void
    {
        $client = $this->client(null);

        for ($i = 0; $i < 50; $i++) {
            $client->meta()->quota()->get();
        }

        self::assertSame([], $this->warnings);
        self::assertStringContainsString("'repeatedRequests' => 'off'", var_export($client->config()->__debugInfo(), true));
    }

    public function test_memory_is_bounded(): void
    {
        $clock = new FakeClock();
        $detector = new RepeatDetector(new RepeatedRequests(threshold: 10, maxKeys: 32), $clock);
        $step = new ExecutionStep('furni.show', null, 404, null, null, null, [new \Furni\Execution\Attempt(1, 404, null, null, null)], CacheStatus::NotCacheable);

        for ($i = 0; $i < 5000; $i++) {
            $detector->observe(new Request('GET', "https://api.furni.info/v1/furni/missing_{$i}"), $step, 'c'.$i, 'u');
            $detector->observe(new Request('GET', 'https://api.furni.info/v1/furni/hot'), $step, 'c'.$i, 'u');
        }

        self::assertLessThanOrEqual(32, $detector->trackedKeys());
        $entries = (new \ReflectionProperty(RepeatDetector::class, 'keys'))->getValue($detector);
        self::assertIsArray($entries);
        foreach ($entries as $entry) {
            self::assertIsArray($entry);
            self::assertLessThanOrEqual(11, count((array) ($entry['hits'] ?? [])), 'at most threshold + 1 timestamps per key');
        }
    }

    public function test_the_logger_carries_the_warning(): void
    {
        $logger = new RecordingLogger();
        $client = $this->client(new RepeatedRequests(threshold: 1), null, $logger);

        $client->meta()->quota()->get();
        $client->meta()->quota()->get();

        $warnings = array_values(array_filter($logger->summary(), static fn(string $l): bool => str_starts_with($l, 'warning:')));
        self::assertCount(1, $warnings);
        self::assertStringContainsString('Furni meta.quota GET /v1/meta/quota was sent 2 times within 1.0 s (more than 1) and cannot be cached, from '.__FILE__, $warnings[0]);
    }

    public function test_settings_are_validated(): void
    {
        $this->expectException(ConfigurationException::class);
        new RepeatedRequests(threshold: 0);
    }
}
