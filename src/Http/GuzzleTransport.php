<?php

declare(strict_types=1);

namespace Furni\Http;

use Furni\Exceptions\TransportException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Handler\CurlMultiHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Pool;
use GuzzleHttp\Promise\Utils as PromiseUtils;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\TransferStats;
use Psr\Http\Message\ResponseInterface;
use Throwable;
use WeakMap;

/**
 * The default transport, built on Guzzle (7 or 8; the SDK uses only what both provide).
 *
 * One Guzzle client, and therefore one curl handle pool, lives as long as this transport. That is
 * what makes connections persist across calls: warm, reused connections answer in roughly half the
 * time of cold ones. Redirects are never followed (Furni.info never redirects, so a redirect means
 * something in front of the API, such as an access proxy's login page, must surface as an error),
 * HTTP error statuses are returned rather than thrown, and gzip is negotiated and decoded.
 *
 * It is an {@see AsyncTransport}: with no custom handler it keeps a second client on its own curl
 * multi handle, on which the scheduler starts requests and collects each completion as it happens.
 *
 * Only Guzzle's own transfer failures ({@see GuzzleException}) become {@see TransportException}s,
 * the failures the SDK may retry. Anything else a handler throws (a bug in a custom handler, an
 * `Error`) surfaces as itself, whichever Guzzle major reports it and on every path: `send()`,
 * `sendConcurrently()` and `poll()`.
 */
final class GuzzleTransport implements AsyncTransport
{
    /** How long one curl select may block while polling; bounds how far a poll overshoots its timeout. */
    private const SELECT_TIMEOUT = 0.01;

    /**
     * The smallest timeout handed to Guzzle, in seconds. A deadline-capped timeout can be a
     * fraction of a millisecond; below this Guzzle 7 (through curl) applied no timeout at all and
     * Guzzle 8 rejects the option, so it is raised to this, and the request still times out.
     */
    private const MIN_TIMEOUT = 0.001;

    /**
     * The Guzzle client of each transport, kept out of the transport's own properties: its handler
     * stack may retain requests as sent (credentials included), and a transport is reachable from
     * stack-trace arguments. Nothing dumped from the SDK's object graph can reach it.
     *
     * @var WeakMap<self, GuzzleClient>|null
     */
    private static ?WeakMap $clients = null;

    /**
     * The asynchronous side of each transport (absent when built on a custom handler), kept out of
     * the transport's own properties for the same reason: a multi handler, the client on it, and
     * the results of started requests not yet polled.
     *
     * @var WeakMap<self, AsyncFlights>|null
     */
    private static ?WeakMap $async = null;

    /**
     * @param callable|null $handler a Guzzle handler, for tests; defaults to Guzzle's best available (curl)
     */
    public function __construct(
        private readonly float $connectTimeout = 3.0,
        private readonly float $timeout = 10.0,
        ?callable $handler = null,
    ) {
        self::$clients ??= new WeakMap();
        self::$clients[$this] = new GuzzleClient([
            'handler' => HandlerStack::create($handler),
            'http_errors' => false,
            'allow_redirects' => false,
            'decode_content' => true,
            'connect_timeout' => self::timeout($this->connectTimeout),
            'timeout' => self::timeout($this->timeout),
        ]);
        self::$async ??= new WeakMap();
        if ($handler === null && function_exists('curl_multi_exec')) {
            $multi = new CurlMultiHandler(['select_timeout' => self::SELECT_TIMEOUT]);
            self::$async[$this] = new AsyncFlights($multi, new GuzzleClient([
                'handler' => HandlerStack::create($multi),
                'http_errors' => false,
                'allow_redirects' => false,
                'decode_content' => true,
                'connect_timeout' => self::timeout($this->connectTimeout),
                'timeout' => self::timeout($this->timeout),
            ]));
        }
    }

    public function supportsAsync(): bool
    {
        return isset(self::$async[$this]);
    }

    public function start(Request $request): int
    {
        $flights = $this->flights();
        $ticket = ++$flights->next;
        $flights->outstanding++;
        $facts = new TransferFacts();
        $options = $this->options($request, $facts);
        $flights->client->sendAsync(self::toPsr($request), $options)->then(
            static function (ResponseInterface $psr) use ($flights, $ticket, $request, $facts): void {
                self::complete($flights, $ticket, static fn(): Response => self::fromPsr($psr, $request, $facts->durationMs, $facts->timings));
            },
            static function (mixed $reason) use ($flights, $ticket, $request, $facts): void {
                self::complete($flights, $ticket, static fn(): TransportException => self::failure($request, $reason, $facts));
            },
        );

        return $ticket;
    }

    /**
     * Records one outcome, whatever happens while converting it: an exception thrown inside a
     * promise callback would otherwise be swallowed, the completion lost, and the scheduler left
     * waiting for it. Such an exception is rethrown by the next {@see poll()}.
     *
     * @param \Closure(): (Response|TransportException) $convert
     */
    private static function complete(AsyncFlights $flights, int $ticket, \Closure $convert): void
    {
        $flights->outstanding--;
        try {
            $flights->results[$ticket] = $convert();
        } catch (Throwable $e) {
            $flights->fatal ??= $e;
        }
    }

    public function poll(float $timeout): array
    {
        $flights = $this->flights();
        $until = hrtime(true) + (int) (max(0.0, $timeout) * 1e9);
        while ($flights->results === [] && $flights->outstanding > 0) {
            $flights->multi->tick();
            PromiseUtils::queue()->run();
            if (hrtime(true) >= $until) {
                break;
            }
        }
        if ($flights->fatal !== null) {
            $fatal = $flights->fatal;
            $flights->fatal = null;

            throw $fatal;
        }
        $results = $flights->results;
        $flights->results = [];

        return $results;
    }

    private function flights(): AsyncFlights
    {
        return self::$async[$this] ?? throw new \LogicException('This transport cannot send asynchronously (built on a custom handler).');
    }

    public function __clone()
    {
        throw new \LogicException('A transport owns a connection pool and cannot be cloned.');
    }

    public function send(Request $request): Response
    {
        $facts = new TransferFacts();
        try {
            $psr = $this->client()->send($this->toPsr($request), $this->options($request, $facts));
        } catch (GuzzleException $e) {
            throw self::transportError($request, $e, $facts);
        }

        return self::fromPsr($psr, $request, $facts->durationMs, $facts->timings);
    }

    public function sendConcurrently(array $requests, int $maxInFlight): array
    {
        if ($requests === []) {
            return [];
        }

        /** @var array<int, TransferFacts> $facts */
        $facts = [];
        /** @var array<int, Response|TransportException> $results */
        $results = [];
        $fatal = null;

        $promises = function () use ($requests, &$facts) {
            foreach ($requests as $i => $request) {
                $facts[$i] = new TransferFacts();
                $options = $this->options($request, $facts[$i]);
                yield $i => fn() => $this->client()->sendAsync(self::toPsr($request), $options);
            }
        };

        $pool = new Pool($this->client(), $promises(), [
            'concurrency' => max(1, $maxInFlight),
            'fulfilled' => static function (ResponseInterface $psr, int|string $i) use ($requests, &$facts, &$results): void {
                $results[(int) $i] = self::fromPsr($psr, $requests[(int) $i], $facts[(int) $i]->durationMs ?? null, $facts[(int) $i]->timings ?? null);
            },
            'rejected' => static function (mixed $reason, int|string $i) use ($requests, &$facts, &$results, &$fatal): void {
                try {
                    $results[(int) $i] = self::failure($requests[(int) $i], $reason, $facts[(int) $i] ?? new TransferFacts());
                } catch (Throwable $e) {
                    $fatal ??= $e;
                }
            },
        ]);
        $pool->promise()->wait();
        if ($fatal !== null) {
            throw $fatal;
        }

        $ordered = [];
        foreach (array_keys($requests) as $i) {
            $ordered[] = $results[$i] ?? TransportException::failed($requests[$i], 'Request produced no result.');
        }

        return $ordered;
    }

    /**
     * @return array{connect_timeout?: float, timeout?: float, on_stats: \Closure(TransferStats): void}
     */
    private function options(Request $request, TransferFacts $facts): array
    {
        $options = ['on_stats' => static function (TransferStats $stats) use ($facts): void {
            $facts->record($stats);
        }];
        if ($request->connectTimeout !== null) {
            $options['connect_timeout'] = self::timeout($request->connectTimeout);
        }
        if ($request->timeout !== null) {
            $options['timeout'] = self::timeout($request->timeout);
        }

        return $options;
    }

    /** A timeout Guzzle accepts and applies (see {@see MIN_TIMEOUT}). */
    private static function timeout(float $seconds): float
    {
        return max(self::MIN_TIMEOUT, $seconds);
    }

    /**
     * A rejected transfer: Guzzle's own failures become TransportExceptions; anything else (an
     * `Error`, a custom handler's bug) is rethrown as itself.
     */
    private static function failure(Request $request, mixed $reason, TransferFacts $facts): TransportException
    {
        if ($reason instanceof GuzzleException) {
            return self::transportError($request, $reason, $facts);
        }
        if ($reason instanceof Throwable) {
            throw $reason;
        }

        return TransportException::failed($request, 'Request failed without an exception.');
    }

    private function client(): GuzzleClient
    {
        return self::$clients[$this] ?? throw new \LogicException('Transport not initialised.');
    }

    private static function toPsr(Request $request): PsrRequest
    {
        return new PsrRequest($request->method, $request->url, $request->headers->all(), $request->body);
    }

    private static function fromPsr(ResponseInterface $psr, Request $request, ?float $durationMs, ?TransferTimings $timings = null): Response
    {
        /** @var array<string, list<string>> $headers */
        $headers = $psr->getHeaders();

        return new Response($psr->getStatusCode(), new Headers($headers), (string) $psr->getBody(), $request, $durationMs, timings: $timings);
    }

    /**
     * Converts a Guzzle failure into a TransportException that retains no credential: Guzzle's
     * exception (which holds the PSR-7 request as sent, Authorization included) is reduced to safe
     * facts and never chained.
     */
    private static function transportError(Request $request, GuzzleException $e, TransferFacts $facts): TransportException
    {
        return TransportException::failed($request, $e->getMessage(), self::diagnose($e, $facts));
    }

    /**
     * `type` (Guzzle's exception class), and when known `errno` (curl's error code), `error`
     * (curl's error text) and `total_time`. The code and timing come from the transfer statistics;
     * a handler that reports none (a mock, the stream handler) leaves the code to the `cURL error
     * N: …` message prefix both Guzzle majors use.
     *
     * @return array<string, string|int|float>
     */
    private static function diagnose(GuzzleException $e, TransferFacts $facts): array
    {
        $out = ['type' => $e::class];
        $message = $e->getMessage();
        $errno = $facts->errno;
        if (preg_match('/cURL error (\d+): (.+?)(?: \((?:see )?https?:[^)]*\))?(?: for \S+)?$/', $message, $m) === 1) {
            $errno ??= (int) $m[1];
            $out['error'] = $m[2];
        }
        if ($errno !== null) {
            $out['errno'] = $errno;
        }
        if ($facts->totalTime !== null) {
            $out['total_time'] = $facts->totalTime;
        }

        return $out;
    }
}
