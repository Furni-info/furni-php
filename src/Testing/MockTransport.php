<?php

declare(strict_types=1);

namespace Furni\Testing;

use Closure;
use Furni\Exceptions\TransportException;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\Transport;
use LogicException;

/**
 * A transport for tests: yours and ours. Answers from a queue of canned responses, or from a
 * handler closure, and records every request it receives. It never touches the network.
 *
 * ```php
 * $transport = new MockTransport();
 * $transport->push(MockResponse::envelope(['api' => 'ok', ...]));
 * $furni = Furni::client('test-key', transport: $transport);
 * ```
 */
final class MockTransport implements Transport
{
    /** @var list<Response|TransportException|Closure(Request): Response> */
    private array $queue = [];

    /** @var list<Request> */
    private array $sent = [];

    /** @var (Closure(Request): Response)|null */
    private ?Closure $handler;

    /** @var list<array{FakeClock, float, ?string}> clock, seconds, URL substring (null: every request) */
    private array $latencies = [];

    /**
     * @param (callable(Request): Response)|null $handler answers every request not served by the queue
     */
    public function __construct(?callable $handler = null)
    {
        $this->handler = $handler === null ? null : Closure::fromCallable($handler);
    }

    /**
     * Queues responses, answered in order. A queued TransportException simulates a network failure;
     * a queued callable is invoked with the request.
     *
     * @param Response|TransportException|(callable(Request): Response) ...$responses
     */
    public function push(Response|TransportException|callable ...$responses): self
    {
        foreach ($responses as $response) {
            $this->queue[] = is_callable($response) ? Closure::fromCallable($response) : $response;
        }

        return $this;
    }

    /**
     * Simulated latency: each request (or each whose URL contains `$urlContains`) advances the fake
     * clock by `$seconds` before it is answered. Deterministic, and no real sleep: pass the same
     * `FakeClock` to the client, and a slow section shows in `execution()` durations and runs into
     * deadlines exactly as a slow server would.
     *
     * ```php
     * $clock = new FakeClock();
     * $transport = UserFixtures::transport()->withLatency($clock, 2.5, urlContains: '/friends');
     * $client = Furni::client('test-key', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock));
     * ```
     */
    public function withLatency(FakeClock $clock, float $seconds, ?string $urlContains = null): self
    {
        $this->latencies[] = [$clock, $seconds, $urlContains];

        return $this;
    }

    public function send(Request $request): Response
    {
        $this->sent[] = $request;
        foreach ($this->latencies as [$clock, $seconds, $urlContains]) {
            if ($urlContains === null || str_contains($request->url, $urlContains)) {
                $clock->advance($seconds);
            }
        }

        $next = array_shift($this->queue);
        if ($next === null) {
            if ($this->handler === null) {
                throw new LogicException(sprintf('MockTransport has no response queued for %s %s.', $request->method, $request->url));
            }
            $next = $this->handler;
        }

        if ($next instanceof TransportException) {
            throw $next->withRequest($request);
        }
        $response = $next instanceof Response ? $next : $next($request);

        return $response->withRequest($request);
    }

    public function sendConcurrently(array $requests, int $maxInFlight): array
    {
        $results = [];
        foreach ($requests as $request) {
            try {
                $results[] = $this->send($request);
            } catch (TransportException $e) {
                $results[] = $e;
            }
        }

        return $results;
    }

    /** @return list<Request> */
    public function sent(): array
    {
        return $this->sent;
    }

    public function sentCount(): int
    {
        return count($this->sent);
    }

    public function lastRequest(): ?Request
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)];
    }

    public function pendingCount(): int
    {
        return count($this->queue);
    }

    /**
     * A transport answering from fixture files, keyed by path and query:
     *
     * - `GET …/v1/meta/coverage?hotel=nl` is answered by `meta.coverage@hotel=nl.json`, else by
     *   `meta.coverage.json` (the path, dots for slashes, without the version prefix).
     * - A file holding a Furni.info envelope (`{data, meta}`) is served as a 200; a file of the
     *   form `{"status": 404, "headers": {…}, "body": {…}}` is served as written.
     * - A request without a fixture is answered 404 `not-found`, so a missing fixture fails
     *   loudly in the test that needed it.
     * - Like the server, a request whose `If-None-Match` equals the fixture's `ETag` is answered
     *   `304 Not Modified` with the fixture's validator and caching headers and no body.
     */
    public static function fixtures(string $directory): self
    {
        $directory = rtrim($directory, '/\\');

        return new self(static function (Request $request) use ($directory): Response {
            $parts = parse_url($request->url);
            $path = (string) preg_replace('#^/v\d+#', '', rawurldecode($parts['path'] ?? '/'));
            $key = str_replace('/', '.', trim($path, '/'));
            $query = $parts['query'] ?? '';

            foreach ($query === '' ? [$key] : ["{$key}@".rawurldecode($query), $key] as $candidate) {
                $file = "{$directory}/{$candidate}.json";
                if (is_file($file)) {
                    $response = self::fromFixture($file);
                    $etag = $response->headers->get('ETag');
                    if ($response->status === 200 && $etag !== null && $request->headers->get('If-None-Match') === $etag) {
                        $kept = array_filter(['ETag' => $etag, 'Cache-Control' => $response->headers->get('Cache-Control'), 'Vary' => $response->headers->get('Vary'), 'X-Request-Id' => $response->headers->get('X-Request-Id'), 'X-RateLimit-Cost' => $response->headers->get('X-RateLimit-Cost')], static fn(?string $v): bool => $v !== null);

                        return new Response(304, new \Furni\Http\Headers($kept), '');
                    }

                    return $response;
                }
            }

            return MockResponse::problem(404, 'not-found', "No fixture for {$key}".($query === '' ? '' : "@{$query}")." in {$directory}.");
        });
    }

    /**
     * Requests sent for one operation, e.g. `sentFor('furni.show')`.
     *
     * @return list<Request>
     */
    public function sentFor(string $operation): array
    {
        return array_values(array_filter($this->sent, static fn(Request $r): bool => $r->operation === $operation));
    }

    /**
     * The decoded query parameters of a request.
     *
     * @return array<string, string>
     */
    public static function queryOf(Request $request): array
    {
        $query = (string) parse_url($request->url, PHP_URL_QUERY);
        $out = [];
        foreach ($query === '' ? [] : explode('&', $query) as $pair) {
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $out[rawurldecode($k)] = rawurldecode($v);
        }

        return $out;
    }

    private static function fromFixture(string $file): Response
    {
        $contents = (string) file_get_contents($file);
        $decoded = json_decode($contents, true);
        if (is_array($decoded) && isset($decoded['status']) && is_int($decoded['status']) && array_key_exists('body', $decoded)) {
            /** @var array<string, string> $headers */
            $headers = is_array($decoded['headers'] ?? null) ? $decoded['headers'] : [];
            $status = $decoded['status'];
            $body = $decoded['body'];
            $problem = is_array($body) && isset($body['type']);

            return $problem
                ? new Response($status, new \Furni\Http\Headers($headers + ['Content-Type' => 'application/problem+json', 'X-Request-Id' => MockResponse::REQUEST_ID]), (string) json_encode($body, JSON_UNESCAPED_SLASHES))
                : MockResponse::json($status, $body, $headers);
        }

        return MockResponse::json(200, $contents);
    }
}
