<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Events;

use Furni\Client;
use Furni\Events\Event;
use Furni\Events\RequestFinished;
use Furni\Furni;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

/**
 * SDK work started inside a listener, including concurrent groups it creates, runs normally but
 * emits no events (to any listener, or the logger). Unrelated concurrent tasks keep theirs, and
 * the suppression ends with the listener: after success, failure and cancellation.
 *
 * Every listener here is bounded (a recursion regression stops at MAX instead of looping).
 */
final class ListenerSuppressionTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures';

    private const MAX = 20;

    private MockTransport $transport;

    private RecordingLogger $logger;

    /** @var list<string> "event operation" for every delivery */
    private array $seen = [];

    private int $spawned = 0;

    /**
     * @param \Closure(Client): mixed $childWork what the listener does when throne finishes
     */
    private function client(\Closure $childWork): Client
    {
        $this->transport = MockTransport::fixtures(self::FIXTURES);
        $this->logger = new RecordingLogger();
        $clock = new FakeClock();
        $client = Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), logger: $this->logger);
        $client->events()->listen(function (Event $e) use ($client, $childWork): void {
            $this->seen[] = $e::name().' '.$e->operation;
            if ($e instanceof RequestFinished && str_contains($e->url, '/furni/throne') && $this->spawned < self::MAX) {
                $this->spawned++;
                $childWork($client);
            }
        });

        return $client;
    }

    /** @return list<string> operations of the requests actually sent */
    private function sent(): array
    {
        return array_map(static fn($r): string => (string) parse_url($r->url, PHP_URL_PATH), $this->transport->sent());
    }

    public function test_a_concurrent_group_started_by_a_listener_emits_nothing(): void
    {
        $client = $this->client(static fn(Client $c) => $c->concurrently(static fn() => $c->raw()->get('/meta/health')));

        $client->furni()->get('throne');

        self::assertSame(['attempt.finished furni.show', 'request.finished furni.show'], $this->seen);
        self::assertSame(1, $this->spawned, 'the listener ran once: the child did not re-trigger it');
        self::assertSame(['/v1/furni/throne', '/v1/meta/health'], $this->sent(), 'the child call itself ran');
        self::assertCount(1, $this->logger->lines, 'the logger saw the throne only');
        self::assertSame(0, $client->events()->silencedTasks());
    }

    public function test_a_listener_inside_a_concurrent_task_keeps_its_siblings_visible(): void
    {
        $client = $this->client(static fn(Client $c) => $c->concurrently(
            static fn() => $c->raw()->get('/meta/health'),
            static fn() => $c->concurrently(static fn() => $c->meta()->changelog()->first()), // a grandchild group
        ));

        $client->concurrently(
            static fn() => $client->furni()->get('throne'),
            static fn() => $client->furni()->get('hc_chr'),   // unrelated sibling
        );
        $client->furni()->get('hc_chr'); // an ordinary call after the batch

        $outcomes = array_count_values($this->seen);
        self::assertSame(3, $outcomes['request.finished furni.show'] ?? 0, 'throne and the unrelated sibling in the batch, then the later call');
        self::assertArrayNotHasKey('request.finished meta.health', $outcomes, 'the listener-started child is silent');
        self::assertArrayNotHasKey('request.finished meta.changelog', $outcomes, '… and so is its grandchild group');
        self::assertArrayNotHasKey('attempt.finished meta.health', $outcomes);
        self::assertSame(1, $this->spawned);
        self::assertContains('/v1/meta/health', $this->sent(), 'the child ran');
        self::assertContains('/v1/meta/changelog', $this->sent(), 'the grandchild ran');
        self::assertSame(2, count(array_filter($this->logger->summary(), static fn(string $l): bool => str_contains($l, 'furni.show GET /v1/furni/hc_chr'))), 'the logger saw the sibling in the batch and the later call');
        self::assertSame(0, $client->events()->silencedTasks());
    }

    public function test_suppression_ends_after_a_failing_child(): void
    {
        $client = $this->client(static fn(Client $c) => $c->concurrently(static fn() => $c->furni()->get('no_such_furni')));   // throws NotFound inside the listener

        $client->furni()->get('throne');
        $this->seen = [];
        $client->meta()->health()->get();
        $client->concurrently(static fn() => $client->hotels()->list());

        self::assertSame(['attempt.finished meta.health', 'request.finished meta.health', 'attempt.finished hotels.index', 'request.finished hotels.index'], $this->seen, 'later calls, sequential and concurrent, emit again');
        self::assertContains('/v1/furni/no_such_furni', $this->sent(), 'the failing child did run');
        self::assertSame(0, $client->events()->silencedTasks());
    }

    public function test_a_failing_child_of_a_listener_inside_a_task(): void
    {
        $client = $this->client(static fn(Client $c) => $c->concurrently(static fn() => $c->furni()->get('no_such_furni')));

        $batch = $client->concurrently(
            static fn() => $client->furni()->get('throne'),   // its listener's child throws NotFound, caught at the listener boundary
            static fn() => $client->furni()->get('hc_chr'),
        );

        self::assertCount(2, $batch, 'both tasks completed: a listener failure never fails the SDK call');
        self::assertSame(2, count(array_filter($this->seen, static fn(string $s): bool => $s === 'request.finished furni.show')), 'throne and the sibling; nothing from the child');
        self::assertNotContains('request.finished furni.show', array_slice($this->seen, 4), 'no stray event later');
        self::assertCount(1, array_filter($this->logger->lines, static fn(array $l): bool => $l['level'] === 'error'), 'the listener failure is reported once');
        self::assertSame(0, $client->events()->silencedTasks());
    }

    public function test_suppression_ends_after_cancellation(): void
    {
        // The listener's child group is still waiting when a sibling fails: fail-fast cancels it.
        $client = $this->client(static fn(Client $c) => $c->concurrently(static fn() => $c->meta()->health()->get()));

        try {
            $client->concurrently(
                static fn() => $client->furni()->get('throne'),
                static function () use ($client): never {
                    $client->furni()->get('hc_chr');
                    throw new \RuntimeException('sibling failed');
                },
            );
            self::fail('expected the sibling failure');
        } catch (\RuntimeException $e) {
            self::assertSame('sibling failed', $e->getMessage(), 'the batch failure propagates; cancellation is not swallowed by the listener boundary');
        }

        $this->seen = [];
        $client->hotels()->list();
        $client->concurrently(static fn() => $client->meta()->changelog()->first());

        self::assertSame(['attempt.finished hotels.index', 'request.finished hotels.index', 'attempt.finished meta.changelog', 'request.finished meta.changelog'], $this->seen);
        self::assertSame(0, $client->events()->silencedTasks());
        self::assertNotContains('/v1/meta/health', $this->sent(), 'the cancelled child never dispatched');
    }
}
