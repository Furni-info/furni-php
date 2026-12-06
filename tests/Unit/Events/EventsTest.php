<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Events;

use Furni\Cache\CacheStatus;
use Furni\Client;
use Furni\Events\AttemptFinished;
use Furni\Events\Event;
use Furni\Events\RequestFailed;
use Furni\Events\RequestFinished;
use Furni\Events\RetryScheduled;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\TransportException;
use Furni\Execution\ExecutionReport;
use Furni\Furni;
use Furni\FurniData;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

/**
 * The event vocabulary across cold requests, fresh hits, 304s, retries and failures, for typed
 * and raw calls alike, and its agreement with `execution()`.
 */
final class EventsTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures';

    private FakeClock $clock;

    /** @var list<Event> */
    private array $events = [];

    private function client(MockTransport $transport, ?string $key = 'test-key', ?RecordingLogger $logger = null): Client
    {
        $this->clock = new FakeClock();
        $client = Furni::client($key, transport: $transport, clock: $this->clock, sleeper: new FakeSleeper($this->clock), logger: $logger);
        $client->events()->listen(function (Event $e): void {
            $this->events[] = $e;
        });

        return $client;
    }

    /** @return list<string> compact event names, e.g. "attempt.finished#1 200" */
    private function trace(): array
    {
        return array_map(static fn(Event $e): string => match (true) {
            $e instanceof AttemptFinished => "attempt #{$e->attempt} ".($e->status ?? 'failed'),
            $e instanceof RetryScheduled => "retry after #{$e->attempt} ({$e->reason})",
            $e instanceof RequestFinished => "finished {$e->status} {$e->cache->value} dispatched={$e->dispatched} cost=".($e->cost ?? 'unknown').($e->coalesced ? ' coalesced' : ''),
            $e instanceof RequestFailed => "failed {$e->error} dispatched={$e->dispatched}",
            default => $e::name(),
        }, $this->events);
    }

    private function lastEvent(): ?Event
    {
        return $this->events === [] ? null : $this->events[array_key_last($this->events)];
    }

    /** Events agree with the report: dispatches, retries, cost, hits, coalesced and steps. */
    private function assertAgrees(ExecutionReport $report): void
    {
        $finished = array_values(array_filter($this->events, static fn(Event $e): bool => $e instanceof RequestFinished));
        $attempts = array_values(array_filter($this->events, static fn(Event $e): bool => $e instanceof AttemptFinished));
        self::assertCount($report->requests, $finished, 'one RequestFinished per logical request (step)');
        self::assertSame($report->network, array_sum(array_map(static fn(RequestFinished $e): int => $e->dispatched, $finished)));
        self::assertSame($report->network, count($attempts), 'one AttemptFinished per physical dispatch');
        self::assertSame($report->retries, array_sum(array_map(static fn(RequestFinished $e): int => $e->retries(), $finished)));
        self::assertSame($report->cost, array_sum(array_map(static fn(RequestFinished $e): int => $e->cost ?? 0, $finished)));
        self::assertSame($report->cacheHits, count(array_filter($finished, static fn(RequestFinished $e): bool => $e->cache === CacheStatus::Hit)));
        self::assertSame($report->revalidated, count(array_filter($finished, static fn(RequestFinished $e): bool => $e->cache === CacheStatus::Revalidated)));
        self::assertSame($report->coalesced, count(array_filter($finished, static fn(RequestFinished $e): bool => $e->coalesced)));
    }

    public function test_a_cold_request_then_a_fresh_hit(): void
    {
        $client = $this->client(MockTransport::fixtures(self::FIXTURES));

        $cold = $client->furni()->get('throne');
        self::assertSame(['attempt #1 200', 'finished 200 miss dispatched=1 cost=1'], $this->trace());
        $this->assertAgrees($cold->execution());

        $this->events = [];
        $hit = $client->furni()->get('throne');
        self::assertSame(['finished 200 hit dispatched=0 cost=0'], $this->trace(), 'a hit is not a request: no attempt, nothing charged');
        $this->assertAgrees($hit->execution());

        $first = $this->events[0];
        self::assertInstanceOf(RequestFinished::class, $first);
        self::assertSame('furni.show', $first->operation);
        self::assertSame('https://api.furni.info/v1/furni/throne', $first->url);
        self::assertSame($hit->response()->requestId(), $first->requestId, 'the stored representation\'s id');
    }

    public function test_a_stale_entry_is_revalidated_with_a_charged_304(): void
    {
        $client = $this->client(MockTransport::fixtures(self::FIXTURES));
        $client->furni()->get('throne');
        $this->clock->advance(3601);
        $this->events = [];

        $revalidated = $client->furni()->get('throne');

        self::assertSame(['attempt #1 304', 'finished 200 revalidated dispatched=1 cost=1'], $this->trace(), 'the 304 is a dispatch; the result is the stored 200');
        $this->assertAgrees($revalidated->execution());
    }

    public function test_a_retried_request_is_one_logical_request(): void
    {
        $transport = new MockTransport();
        $transport->push(
            TransportException::failed(new Request('GET', 'https://api.furni.info/v1/furni/throne'), 'cURL error 7: Failed to connect'),
            MockResponse::envelope(\Furni\Tests\Support\Fixtures::data('furni.throne'), null, ['X-RateLimit-Cost' => '1', 'X-Request-Id' => '01K0000000000000000000000B']),
        );
        $client = $this->client($transport);

        $item = $client->furni()->get('throne');

        self::assertSame(['attempt #1 failed', 'retry after #1 (transport)', 'attempt #2 200', 'finished 200 not-cacheable dispatched=2 cost=1'], $this->trace());
        $retry = $this->events[1];
        self::assertInstanceOf(RetryScheduled::class, $retry);
        self::assertGreaterThan(0, $retry->waitSeconds);
        $calls = array_unique(array_map(static fn(Event $e): string => $e->call, $this->events));
        self::assertCount(1, $calls, 'one correlation id for the logical request');
        $this->assertAgrees($item->execution());
        self::assertSame(1, $item->execution()->retries);
    }

    public function test_a_final_failure_after_retries(): void
    {
        $transport = new MockTransport();
        $failure = TransportException::failed(new Request('GET', 'https://api.furni.info/v1/furni/throne'), 'cURL error 28: Operation timed out');
        $transport->push($failure, $failure);
        $client = $this->client($transport);

        try {
            $client->furni()->get('throne');
            self::fail('expected a TransportException');
        } catch (TransportException) {
        }

        self::assertSame(['attempt #1 failed', 'retry after #1 (transport)', 'attempt #2 failed', 'failed TransportException dispatched=2'], $this->trace());
        $failed = $this->events[3];
        self::assertInstanceOf(RequestFailed::class, $failed);
        self::assertNull($failed->status);
        self::assertNull($failed->cost, 'attempts were sent and none reported a cost: unknown, not 0');
        self::assertStringContainsString('Operation timed out', $failed->message);
    }

    public function test_a_failure_before_any_request(): void
    {
        $client = $this->client(new MockTransport(), key: null);

        $this->expectException(MissingApiKeyException::class);
        try {
            $client->furni()->get('throne');
        } finally {
            self::assertSame(['failed MissingApiKeyException dispatched=0'], $this->trace());
            $failed = $this->events[0];
            self::assertInstanceOf(RequestFailed::class, $failed);
            self::assertSame(0, $failed->cost, 'nothing was sent, so nothing was charged');
        }
    }

    public function test_an_error_status_is_a_finished_request_that_becomes_an_exception(): void
    {
        $client = $this->client(MockTransport::fixtures(self::FIXTURES));

        self::assertNull($client->furni()->find('no_such_item'));

        self::assertSame(['attempt #1 404', 'finished 404 not-cacheable dispatched=1 cost=unknown'], $this->trace());
    }

    public function test_raw_and_typed_calls_share_the_same_boundary(): void
    {
        $client = $this->client(MockTransport::fixtures(self::FIXTURES));

        $client->hotel(Hotel::NL)->furni()->get('throne');
        $typed = $this->trace();
        $this->events = [];
        $client->withCache(\Furni\Cache\Cache::bypass())->raw()->get('/furni/throne', ['hotel' => 'nl']);

        self::assertSame(['attempt #1 200', 'finished 200 miss dispatched=1 cost=1'], $typed);
        self::assertSame(['attempt #1 200', 'finished 200 bypass dispatched=1 cost=1'], $this->trace());
        $raw = $this->lastEvent();
        self::assertInstanceOf(RequestFinished::class, $raw);
        self::assertSame('furni.show', $raw->operation, 'raw() still names a known operation');
    }

    public function test_concurrent_and_coalesced_requests_are_reported_once(): void
    {
        $client = $this->client(MockTransport::fixtures(self::FIXTURES));

        $results = $client->concurrently(
            static fn() => $client->furni()->get('throne'),
            static fn() => $client->furni()->get('throne'),
            static fn() => $client->meta()->health()->get(),
        );

        $attempts = array_filter($this->events, static fn(Event $e): bool => $e instanceof AttemptFinished);
        self::assertCount(2, $attempts, 'two physical requests: throne once, health once');
        $coalesced = array_values(array_filter($this->events, static fn(Event $e): bool => $e instanceof RequestFinished && $e->coalesced));
        self::assertCount(1, $coalesced);
        self::assertSame(0, $coalesced[0]->dispatched);
        self::assertSame(0, $coalesced[0]->cost, 'the shared request is charged once, to its leader');
        self::assertNotNull($coalesced[0]->sharedRequestId);
        $this->assertAgrees($results->execution());
        self::assertSame(2, $results->execution()->network);
    }

    public function test_per_request_ordering_under_concurrency(): void
    {
        $transport = new MockTransport();
        $failure = TransportException::failed(new Request('GET', 'https://api.furni.info/v1/meta/health'), 'reset');
        $transport->push($failure, MockResponse::envelope(\Furni\Tests\Support\Fixtures::data('meta.health')), MockResponse::envelope(\Furni\Tests\Support\Fixtures::data('meta.health')));
        $client = $this->client($transport);

        $client->concurrently(
            static fn() => $client->meta()->health()->get(),
            static fn() => $client->raw()->get('/meta/changelog'),
        );

        // Across tasks events interleave; within one logical request they keep their order.
        $byCall = [];
        foreach ($this->events as $e) {
            $byCall[$e->call][] = $e::name();
        }
        foreach ($byCall as $names) {
            self::assertContains(end($names), ['request.finished', 'request.failed'], 'the outcome comes last');
            $attempts = array_keys(array_filter($names, static fn(string $n): bool => $n === 'attempt.finished'));
            $retries = array_keys(array_filter($names, static fn(string $n): bool => $n === 'retry.scheduled'));
            foreach ($retries as $i => $position) {
                self::assertGreaterThan($attempts[$i], $position, 'a retry decision follows the attempt it retries');
            }
        }
        self::assertCount(2, $byCall);
    }

    public function test_an_enriched_operation_agrees_with_its_report(): void
    {
        $client = $this->client(MockTransport::fixtures(self::FIXTURES));
        $client->furni()->item('xmas_c20_angel')->revisions()->get(); // warm one entry, so the enriched run mixes hits and dispatches
        $this->events = [];

        $results = $client->hotel(Hotel::COM)->furni()->search('angel')->with(FurniData::Revisions)->list();

        $this->assertAgrees($results->execution());
        self::assertSame(3, $results->execution()->requests);
        self::assertSame(1, $results->execution()->cacheHits);
    }

    public function test_the_logger_writes_one_line_per_request_and_warns_on_retries(): void
    {
        $logger = new RecordingLogger();
        $transport = new MockTransport();
        $transport->push(
            TransportException::failed(new Request('GET', 'https://api.furni.info/v1/furni/throne'), 'cURL error 7: Failed to connect'),
            MockResponse::envelope(\Furni\Tests\Support\Fixtures::data('furni.throne'), null, ['X-RateLimit-Cost' => '1', 'X-Request-Id' => '01K0000000000000000000000B']),
            MockResponse::problem(429, 'rate-limit-exceeded', 'daily', ['layer' => 'daily']),
        );
        $client = $this->client($transport, logger: $logger);

        $client->furni()->get('throne');
        try {
            $client->furni()->get('xmas_c20_angel');
        } catch (\Furni\Exceptions\RateLimitExceededException) {
        }

        $lines = $logger->summary();
        self::assertCount(3, $lines);
        self::assertSame('warning: Furni furni.show GET /v1/furni/throne: attempt 1 failed without a response; retrying in '.sprintf('%.2f', $this->waitOf(1)).' s (transport)', $lines[0]);
        self::assertMatchesRegularExpression('#^debug: Furni furni\.show GET /v1/furni/throne: 200, cache not-cacheable, 2 attempt\(s\), cost 1, \d+ ms, request 01K0000000000000000000000B$#', $lines[1], 'waits count towards the duration');
        self::assertMatchesRegularExpression('#^warning: Furni furni\.show GET /v1/furni/xmas_c20_angel: 429, cache not-cacheable, 1 attempt\(s\), cost unknown, \d+ ms, request \w+$#', $lines[2]);
        self::assertSame('request.finished', $logger->lines[1]['context']['event']);
        self::assertArrayNotHasKey('headers', $logger->lines[1]['context']);
    }

    private function waitOf(int $attempt): float
    {
        foreach ($this->events as $e) {
            if ($e instanceof RetryScheduled && $e->attempt === $attempt) {
                return $e->waitSeconds;
            }
        }

        return -1.0;
    }

    public function test_events_are_plain_serializable_data(): void
    {
        $client = $this->client(MockTransport::fixtures(self::FIXTURES));
        $client->furni()->get('throne');

        foreach ($this->events as $event) {
            $round = unserialize(serialize($event));
            self::assertEquals($event, $round);
            $json = json_encode($event, JSON_THROW_ON_ERROR);
            self::assertEquals($event->toArray(), json_decode($json, true));
            foreach ($event->toArray() as $value) {
                self::assertTrue($value === null || is_scalar($value), 'allowlisted scalars only');
            }
        }
    }
}
