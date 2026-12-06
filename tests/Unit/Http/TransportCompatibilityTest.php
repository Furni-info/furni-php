<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Exceptions\DeadlineExceededException;
use Furni\Exceptions\TransportException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\Http\GuzzleTransport;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Tests\Support\LocalServers;
use PHPUnit\Framework\TestCase;

/**
 * The real Guzzle/curl transport, on whichever Guzzle major is installed, against local servers:
 * failure diagnostics, timeouts, retries within a deadline, redirects across origins, coalescing,
 * fail-fast cleanup, and programming errors inside a handler. CI runs this on Guzzle 7 and 8.
 */
final class TransportCompatibilityTest extends TestCase
{
    private const KEY = 'v4.local.SENTINEL-TRANSPORT-KEY-5e1c';

    private const EXTRA = ['X-Perimeter-Client-Secret' => 'SENTINEL-TRANSPORT-SECRET-a93f'];

    private static string $echo = '';

    private static string $delayed = '';

    private static string $otherOrigin = '';

    private static string $otherOriginLog = '';

    public static function setUpBeforeClass(): void
    {
        self::$echo = LocalServers::echo();
        self::$delayed = LocalServers::delayed();
        self::$otherOriginLog = (string) tempnam(sys_get_temp_dir(), 'furni-origin-');
        self::$otherOrigin = LocalServers::echo(['ECHO_LOG' => self::$otherOriginLog]);
    }

    public static function tearDownAfterClass(): void
    {
        LocalServers::stopAll();
        @unlink(self::$otherOriginLog);
    }

    private static function elapsed(float $since): float
    {
        return microtime(true) - $since;
    }

    // --- failures and their diagnostics --------------------------------------------------------

    public function test_a_refused_connection_keeps_real_redacted_diagnostics(): void
    {
        $base = 'http://127.0.0.1:'.LocalServers::closedPort().'/v1';
        $client = Furni::client(self::KEY, baseUrl: $base, headers: self::EXTRA, profile: Profile::interactive()->with(transportRetries: 0));

        try {
            $client->meta()->quota()->get();
            self::fail('expected a TransportException');
        } catch (TransportException $e) {
            $facts = $e->diagnostics();
            self::assertSame(7, $facts['errno'] ?? null, 'curl\'s CURLE_COULDNT_CONNECT, from the transfer statistics');
            self::assertIsFloat($facts['total_time'] ?? null);
            self::assertIsString($facts['type'] ?? null);
            self::assertStringContainsString('cURL error 7', $e->getMessage());
            $dump = print_r($e, true).$e->getTraceAsString().json_encode($facts);
            self::assertStringNotContainsString('SENTINEL', $dump);
        }
    }

    public function test_concurrent_failures_keep_their_diagnostics_too(): void
    {
        $base = 'http://127.0.0.1:'.LocalServers::closedPort().'/v1';
        $client = Furni::client(baseUrl: $base, profile: Profile::interactive()->with(transportRetries: 0));

        try {
            $client->concurrently(static fn() => $client->meta()->health()->get(), static fn() => $client->meta()->changelog()->first());
            self::fail('expected a TransportException');
        } catch (TransportException $e) {
            self::assertSame(7, $e->diagnostics()['errno'] ?? null, 'the completion-driven (async) path reports the same facts');
        }
    }

    public function test_a_request_timeout_is_a_timed_transport_failure(): void
    {
        $started = microtime(true);
        try {
            (new GuzzleTransport(1.0, 0.3))->send(new Request('GET', self::$delayed.'/delay/2000/timeout'));
            self::fail('expected a timeout');
        } catch (TransportException $e) {
            self::assertSame(28, $e->diagnostics()['errno'] ?? null, 'CURLE_OPERATION_TIMEDOUT');
            self::assertLessThan(1.5, self::elapsed($started));
        }
    }

    public function test_a_sub_millisecond_timeout_still_bounds_the_request(): void
    {
        // A deadline-capped timeout can be a fraction of a millisecond. It must still time out
        // (Guzzle 7 treated it as "no timeout"; Guzzle 8 rejects it as an invalid option).
        $request = (new Request('GET', self::$delayed.'/delay/1500/tiny'))->withTimeouts(1.0, 0.0004);
        $started = microtime(true);
        foreach (['sync' => false, 'async' => true] as $mode => $async) {
            $transport = new GuzzleTransport(1.0, 10.0);
            $result = $async ? self::sendAsync($transport, $request) : self::sendSync($transport, $request);
            self::assertInstanceOf(TransportException::class, $result, "{$mode}: bounded, not answered after 1.5 s");
            self::assertSame(28, $result->diagnostics()['errno'] ?? null, "{$mode}: a timeout, not an invalid-option error");
        }
        self::assertLessThan(1.5, self::elapsed($started));
    }

    public function test_retries_stop_within_the_deadline(): void
    {
        $profile = Profile::interactive()->with(timeout: 0.3, transportRetries: 3, transportBackoff: 0.05, transportBackoffCap: 0.05, wallBudget: 0.5);
        $client = Furni::client(baseUrl: self::$delayed, profile: $profile);
        $started = microtime(true);

        try {
            $client->raw()->get('/delay/3000/retried');
            self::fail('expected the budget to run out');
        } catch (TransportException | DeadlineExceededException $e) {
            self::assertGreaterThanOrEqual(1, count($e->attemptLog()));
            self::assertLessThanOrEqual(3, count($e->attemptLog()), 'the deadline, not the retry count, ended it');
            self::assertLessThan(1.2, self::elapsed($started), 'never past the wall budget by more than one capped attempt');
        }
        self::assertSame(200, $client->raw()->get('/delay/10/after')->response()->status(), 'the client is usable afterwards');
    }

    // --- redirects -----------------------------------------------------------------------------

    public function test_a_cross_origin_redirect_is_not_followed_and_leaks_nothing(): void
    {
        file_put_contents(self::$otherOriginLog, '');
        $target = self::$otherOrigin.'/echo';
        $client = Furni::client(self::KEY, baseUrl: self::$echo, headers: self::EXTRA);

        try {
            $client->raw()->get('/redirect-to', ['to' => $target]);
            self::fail('expected the redirect to surface');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('redirect (HTTP 302 to '.$target.')', $e->getMessage());
        }
        $direct = (new GuzzleTransport())->send((new Request('GET', self::$echo.'/redirect-to?to='.rawurlencode($target)))->withHeader('Authorization', 'Bearer '.self::KEY));

        self::assertSame(302, $direct->status, 'the transport returns redirects, never follows them');
        self::assertSame('', (string) file_get_contents(self::$otherOriginLog), 'the other origin received no request, so no credential');
    }

    // --- concurrency, coalescing, fail-fast ----------------------------------------------------

    public function test_identical_concurrent_requests_share_one_dispatch(): void
    {
        $client = Furni::client(baseUrl: self::$delayed, profile: Profile::interactive()->with(transportRetries: 0));
        $client->raw()->get('/reset');

        $batch = $client->concurrently(
            static fn() => $client->raw()->get('/delay/300/same'),
            static fn() => $client->raw()->get('/delay/300/same'),
            static fn() => $client->raw()->get('/delay/100/other'),
        );

        self::assertSame(1, $batch->execution()->coalesced);
        self::assertSame(2, $batch->execution()->network);
        $stats = $client->raw()->get('/stats')->data();
        self::assertIsArray($stats);
        self::assertIsArray($stats['log']);
        // Only this batch's requests: another test's timed-out request (`/delay/2000/timeout`) can
        // still finish on the shared server after `/reset`, in random test order.
        $ours = array_values(array_filter($stats['log'], static fn(mixed $entry): bool => is_array($entry) && in_array($entry['id'] ?? null, ['same', 'other'], true)));
        self::assertCount(2, $ours, 'the server saw each distinct request once');
        self::assertSame(0, $client->runtime()->coalescing->outstanding());
    }

    public function test_attempts_report_where_the_time_went_and_null_when_there_was_no_transfer(): void
    {
        $client = Furni::client(baseUrl: self::$delayed, profile: Profile::interactive()->with(transportRetries: 0));
        $seen = [];
        $client->events()->listen(static function (\Furni\Events\Event $e) use (&$seen): void {
            if ($e instanceof \Furni\Events\AttemptFinished) {
                $seen[] = $e;
            }
        });

        $batch = $client->concurrently(
            static fn() => $client->raw()->get('/delay/200/timed'),
            static fn() => $client->raw()->get('/delay/200/timed'),
        );

        [$leader, $follower] = $batch->execution()->steps;
        $timings = $leader->attempts[0]->timings;
        self::assertNotNull($timings, 'curl measured the transfer');
        self::assertNotNull($timings->connectMs);
        self::assertNull($timings->tlsMs, 'plain HTTP: no TLS handshake, so unknown, never 0');
        self::assertGreaterThanOrEqual(150.0, (float) $timings->firstByteMs, 'the server waited 200 ms before the first byte');
        self::assertTrue($follower->coalesced);
        self::assertNull($follower->attempts[0]->timings ?? null, 'a coalesced caller made no transfer: null, never the leader\'s');
        self::assertCount(1, $seen, 'one transfer, one attempt event');
        self::assertSame($timings->firstByteMs, $seen[0]->timings?->firstByteMs);
        self::assertSame($timings->connectMs, $seen[0]->toArray()['connectMs']);

        $cached = Furni::client(baseUrl: self::$echo);
        $cached->raw()->get('/cached');
        $again = $cached->concurrently(static fn() => $cached->raw()->get('/cached'));
        $hit = $again->execution()->steps[0];
        self::assertSame(\Furni\Cache\CacheStatus::Hit, $hit->cache);
        self::assertSame([], $hit->attempts, 'a cache hit made no attempt, so it has no timings');
    }

    public function test_fail_fast_cleans_up_and_the_client_stays_usable(): void
    {
        $client = Furni::client(baseUrl: self::$delayed, profile: Profile::interactive()->with(transportRetries: 0));

        try {
            $client->concurrently(
                static fn() => $client->raw()->get('/delay/500/slow'),
                static function () use ($client): never {
                    $client->raw()->get('/delay/50/fast');
                    throw new \RuntimeException('task failed');
                },
            );
            self::fail('expected the task failure');
        } catch (\RuntimeException $e) {
            self::assertSame('task failed', $e->getMessage());
        }

        self::assertSame(0, $client->runtime()->coalescing->outstanding());
        self::assertSame(200, $client->raw()->get('/delay/10/after')->response()->status());
        self::assertCount(2, $client->concurrently(
            static fn() => $client->raw()->get('/delay/20/a'),
            static fn() => $client->raw()->get('/delay/10/b'),
        ));
    }

    // --- programming errors --------------------------------------------------------------------

    public function test_an_error_inside_a_handler_is_not_a_network_failure(): void
    {
        $transport = new GuzzleTransport(1.0, 1.0, static function (): never {
            throw new \LogicException('a bug in a custom handler');
        });

        foreach (['send' => static fn() => $transport->send(new Request('GET', 'http://127.0.0.1/v1/x')), 'sendConcurrently' => static fn() => $transport->sendConcurrently([new Request('GET', 'http://127.0.0.1/v1/x')], 1)] as $path => $call) {
            try {
                $call();
                self::fail("{$path}: expected the LogicException");
            } catch (\LogicException $e) {
                self::assertSame('a bug in a custom handler', $e->getMessage(), "{$path}: surfaces as itself, never as a retryable TransportException");
            }
        }
    }

    // --- helpers -------------------------------------------------------------------------------

    private static function sendSync(GuzzleTransport $transport, Request $request): Response|TransportException
    {
        try {
            return $transport->send($request);
        } catch (TransportException $e) {
            return $e;
        }
    }

    private static function sendAsync(GuzzleTransport $transport, Request $request): Response|TransportException
    {
        self::assertTrue($transport->supportsAsync());
        $ticket = $transport->start($request);
        for ($i = 0; $i < 500; $i++) {
            $results = $transport->poll(0.01);
            if (isset($results[$ticket])) {
                return $results[$ticket];
            }
        }
        self::fail('no async result');
    }
}
