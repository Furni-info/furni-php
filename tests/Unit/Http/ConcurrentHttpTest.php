<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Client;
use Furni\Exceptions\DeadlineExceededException;
use Furni\Furni;
use Furni\Http\GuzzleTransport;
use Furni\Profile;
use Furni\RawResult;
use PHPUnit\Framework\TestCase;

/**
 * Real concurrent HTTP: the scheduler, the pooled Guzzle transport and curl, against a local
 * non-blocking server that delays each response and **records how many requests it held open at
 * once** (explicit overlap instrumentation; wall-clock timing only supplements it). No external
 * network.
 */
final class ConcurrentHttpTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static string $base = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket, 'a local port');
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $port = (int) substr($name, (int) strrpos($name, ':') + 1);

        $process = proc_open([PHP_BINARY, __DIR__.'/../../Support/delayed-server.php', (string) $port], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process, 'the delayed server starts');
        self::$server = $process;
        self::$base = "http://127.0.0.1:{$port}/v1";

        for ($i = 0; $i < 100; $i++) {
            $probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($probe !== false) {
                fclose($probe);

                return;
            }
            usleep(50_000);
        }
        self::fail('The delayed server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    private function client(?Profile $profile = null): Client
    {
        $client = Furni::client(baseUrl: self::$base, transport: new GuzzleTransport(2.0, 10.0), profile: $profile ?? Profile::interactive()->with(transportRetries: 0));
        $client->raw()->get('/reset');

        return $client;
    }

    /** @return array{max_open: int, log: array<string, array{id: string, start: float, end: ?float, open_at_start: int}>} */
    private function stats(Client $client): array
    {
        $data = $client->raw()->get('/stats')->data();
        self::assertIsArray($data);
        /** @var array{max_open: int, log: array<string, array{id: string, start: float, end: ?float, open_at_start: int}>} $data */
        return $data;
    }

    /** @return \Closure(): RawResult */
    private static function delayed(Client $client, int $ms, string $id): \Closure
    {
        return static fn(): RawResult => $client->raw()->get("/delay/{$ms}/{$id}");
    }

    public function test_sequential_calls_never_overlap(): void
    {
        $client = $this->client();
        $client->raw()->get('/delay/100/s1');
        $client->raw()->get('/delay/100/s2');

        self::assertSame(1, $this->stats($client)['max_open']);
    }

    public function test_concurrent_tasks_are_really_concurrent_http(): void
    {
        $client = $this->client();
        $started = microtime(true);
        $results = $client->concurrently(
            self::delayed($client, 400, 'a'),
            self::delayed($client, 400, 'b'),
            self::delayed($client, 400, 'c'),
            self::delayed($client, 400, 'd'),
        );
        $elapsed = microtime(true) - $started;

        $stats = $this->stats($client);
        self::assertSame(4, $stats['max_open'], 'the server held all four requests open at the same time');
        self::assertLessThan(1.2, $elapsed, sprintf('4 × 400 ms took %.2f s: overlapped, not 1.6 s sequential', $elapsed));
        self::assertSame(4, $results->dispatches());
        self::assertSame(['a', 'b', 'c', 'd'], array_map(static fn(RawResult $r): mixed => is_array($r->data()) ? $r->data()['id'] : null, $results->toArray()));
    }

    public function test_max_in_flight_is_enforced_on_the_wire(): void
    {
        $client = $this->client(Profile::interactive()->with(transportRetries: 0, maxInFlight: 2));
        $started = microtime(true);
        $client->concurrently(
            self::delayed($client, 300, 'm1'),
            self::delayed($client, 300, 'm2'),
            self::delayed($client, 300, 'm3'),
            self::delayed($client, 300, 'm4'),
        );
        $elapsed = microtime(true) - $started;

        self::assertSame(2, $this->stats($client)['max_open'], 'never more than two in flight');
        self::assertGreaterThan(0.55, $elapsed, 'two rounds of 300 ms');
    }

    public function test_results_keep_input_order_when_responses_finish_out_of_order(): void
    {
        $client = $this->client();
        $results = $client->concurrently(
            self::delayed($client, 450, 'slow'),
            self::delayed($client, 50, 'fast'),
            self::delayed($client, 250, 'middle'),
        );

        $log = $this->stats($client)['log'];
        self::assertLessThan($log['slow']['end'], $log['fast']['end'], 'the server finished them out of order');
        self::assertSame(['slow', 'fast', 'middle'], array_map(static fn(RawResult $r): mixed => is_array($r->data()) ? $r->data()['id'] : null, $results->toArray()), 'results in input order');
    }

    /** Regression: a task resumes when its own response arrives, not with its batch. */
    public function test_a_fast_short_budget_task_returns_before_a_slow_request_finishes(): void
    {
        $client = $this->client(Profile::background()->with(transportRetries: 0, wallBudget: 10.0));
        $short = $client->withProfile(Profile::interactive()->with(transportRetries: 0, wallBudget: 0.5));
        $started = microtime(true);
        $fastReturned = INF;

        $client->concurrently(
            self::delayed($client, 1500, 'slow'),
            static function () use ($short, &$fastReturned): void {
                $short->raw()->get('/delay/100/fast');
                $fastReturned = microtime(true);
            },
        );

        $log = $this->stats($client)['log'];
        self::assertLessThan($log['slow']['end'], $fastReturned, 'the fast task returned while the slow request was still open on the server');
        self::assertLessThan(0.5, $fastReturned - $started, sprintf('within its own 0.5 s budget (%.3f s)', $fastReturned - $started));
    }

    public function test_follow_up_work_uses_a_freed_slot_while_a_slow_request_is_outstanding(): void
    {
        $client = $this->client(Profile::interactive()->with(transportRetries: 0, maxInFlight: 2));

        $client->concurrently(
            self::delayed($client, 1500, 'slow'),
            static fn(): array => [$client->raw()->get('/delay/100/first'), $client->raw()->get('/delay/100/follow-up')],
            self::delayed($client, 100, 'queued'),
        );

        $stats = $this->stats($client);
        $log = $stats['log'];
        self::assertLessThan($log['slow']['end'], $log['queued']['start'], 'queued work took the slot freed by the first fast request');
        self::assertLessThan($log['slow']['end'], $log['follow-up']['start'], 'the follow-up did not wait for the slow request');
        self::assertSame(2, $stats['max_open'], 'never more than maxInFlight on the wire');
    }

    public function test_a_queued_request_fails_at_its_own_deadline_and_never_reaches_the_server(): void
    {
        $client = $this->client(Profile::background()->with(transportRetries: 0, maxInFlight: 1, wallBudget: 10.0));
        $short = $client->withProfile(Profile::interactive()->with(transportRetries: 0, maxInFlight: 1, wallBudget: 0.3));
        $started = microtime(true);
        $failedAfter = INF;

        $client->concurrently(
            self::delayed($client, 1500, 'slow'),
            static function () use ($short, $started, &$failedAfter): void {
                try {
                    $short->raw()->get('/delay/10/queued');
                } catch (DeadlineExceededException) {
                    $failedAfter = microtime(true) - $started;
                }
            },
        );

        self::assertLessThan(0.6, $failedAfter, sprintf('at its own deadline (%.3f s), not when the slot freed at 1.5 s', $failedAfter));
        self::assertArrayNotHasKey('queued', $this->stats($client)['log'], 'it never reached the server');
    }
}
