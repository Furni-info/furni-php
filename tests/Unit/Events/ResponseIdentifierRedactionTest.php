<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Events;

use Furni\Cache\CacheStatus;
use Furni\Client;
use Furni\Events\AttemptFinished;
use Furni\Events\Event;
use Furni\Events\RequestFinished;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

/**
 * Identifiers the server supplies (`X-Request-Id`) are external text: a configured secret echoed
 * there must not reach diagnostics. The wire response, the cache and `response()` keep it as sent;
 * only the diagnostic boundary scrubs it. Synthetic sentinels only.
 */
final class ResponseIdentifierRedactionTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures';

    private const KEY = 'v4.local.SENTINEL-ECHOED-KEY-7d21';

    private const SECRET = 'SENTINEL-ECHOED-PERIMETER-SECRET-0b9e';

    private const ORDINARY = '01K2ORDINARYREQUESTID00000';

    private FakeClock $clock;

    /** @var list<Event> */
    private array $events = [];

    private RecordingLogger $logger;

    /** Serves the fixtures, with `X-Request-Id` chosen per classname. */
    private function client(): Client
    {
        $fixtures = MockTransport::fixtures(self::FIXTURES);
        $transport = new MockTransport(static function (Request $request) use ($fixtures): Response {
            $answer = $fixtures->send($request);
            $id = match (true) {
                str_contains($request->url, '/furni/throne') => self::KEY,
                str_contains($request->url, '/furni/hc_chr') => self::SECRET,
                default => self::ORDINARY,
            };

            return new Response($answer->status, $answer->headers->with('X-Request-Id', $id), $answer->body, $answer->request, $answer->durationMs);
        });
        $this->clock = new FakeClock();
        $this->logger = new RecordingLogger();
        $client = Furni::client(self::KEY, headers: ['X-Perimeter-Client-Secret' => self::SECRET], transport: $transport, clock: $this->clock, sleeper: new FakeSleeper($this->clock), logger: $this->logger);
        $client->events()->listen(function (Event $e): void {
            $this->events[] = $e;
        });

        return $client;
    }

    /** Every representation of the collected events and logs. */
    private function surfaces(): string
    {
        ob_start();
        var_dump($this->events);

        return (string) ob_get_clean()
            .serialize($this->events)
            .json_encode($this->events)
            .print_r($this->events, true)
            .var_export(array_map(static fn(Event $e): array => $e->toArray(), $this->events), true)
            .$this->logger->dump();
    }

    private function assertNoSentinel(): void
    {
        $surfaces = $this->surfaces();
        self::assertStringNotContainsString('SENTINEL', $surfaces);
        foreach ($this->events as $event) {
            foreach (get_object_vars($event) as $name => $value) {
                self::assertFalse(is_string($value) && str_contains($value, 'SENTINEL'), "{$event::name()}->{$name} carries a secret");
            }
        }
    }

    /** @return list<RequestFinished> */
    private function finished(): array
    {
        return array_values(array_filter($this->events, static fn(Event $e): bool => $e instanceof RequestFinished));
    }

    public function test_attempt_and_request_identifiers_echoing_a_secret_are_scrubbed(): void
    {
        $client = $this->client();

        $item = $client->furni()->get('throne');   // the key echoed back
        $other = $client->furni()->get('hc_chr');  // the extra-header secret echoed back

        $this->assertNoSentinel();
        $attempts = array_values(array_filter($this->events, static fn(Event $e): bool => $e instanceof AttemptFinished));
        self::assertSame(['[redacted]', '[redacted]'], array_map(static fn(AttemptFinished $e): ?string => $e->requestId, $attempts));
        self::assertSame(['[redacted]', '[redacted]'], array_map(static fn(RequestFinished $e): ?string => $e->requestId, $this->finished()));

        // The diagnostic boundary only: the result keeps what the server sent.
        self::assertSame(self::KEY, $item->response()->requestId());
        self::assertSame(self::SECRET, $other->response()->requestId());
    }

    public function test_cached_and_revalidated_identifiers_are_scrubbed(): void
    {
        $client = $this->client();
        $client->furni()->get('throne');
        $this->events = [];

        $hit = $client->furni()->get('throne');
        $this->clock->advance(3601);
        $revalidated = $client->furni()->get('throne');

        self::assertSame([CacheStatus::Hit, CacheStatus::Revalidated], array_map(static fn(RequestFinished $e): CacheStatus => $e->cache, $this->finished()));
        $this->assertNoSentinel();
        self::assertSame(self::KEY, $hit->response()->requestId(), 'the cached representation is untouched');
        self::assertSame(self::KEY, $revalidated->response()->requestId());
    }

    public function test_a_coalesced_join_scrubs_the_shared_identifier(): void
    {
        $client = $this->client();

        $batch = $client->concurrently(
            static fn() => $client->furni()->get('hc_chr'),
            static fn() => $client->furni()->get('hc_chr'),
        );

        $joins = array_values(array_filter($this->finished(), static fn(RequestFinished $e): bool => $e->coalesced));
        self::assertCount(1, $joins);
        self::assertSame('[redacted]', $joins[0]->sharedRequestId);
        $this->assertNoSentinel();
        self::assertSame(1, $batch->execution()->coalesced, 'accounting is unchanged');
        self::assertSame(1, $batch->execution()->network);
    }

    public function test_ordinary_identifiers_are_preserved(): void
    {
        $client = $this->client();

        $client->meta()->health()->get();

        self::assertSame([self::ORDINARY], array_map(static fn(RequestFinished $e): ?string => $e->requestId, $this->finished()));
        self::assertStringContainsString('request '.self::ORDINARY, implode("\n", $this->logger->summary()));
        self::assertSame(self::ORDINARY, $this->logger->lines[0]['context']['requestId'] ?? null);
    }
}
