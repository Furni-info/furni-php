<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use Closure;
use Furni\Exceptions\TransportException;
use Furni\Http\AsyncTransport;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\FakeClock;

/**
 * A deterministic asynchronous transport on a FakeClock: each request completes `delay` seconds
 * after it was started, and `poll()` advances the clock to the next completion (or by its timeout).
 * It records when each request started and completed, and the most requests it ever had in flight.
 */
final class AsyncFakeTransport implements AsyncTransport
{
    /** @var list<array{url: string, path: string, at: float, timeout: ?float, connectTimeout: ?float}> */
    public array $starts = [];

    /** @var list<array{path: string, at: float}> */
    public array $completions = [];

    public int $maxConcurrent = 0;

    /** @var array<int, array{at: float, result: Response|TransportException, path: string}> */
    private array $flying = [];

    private int $next = 0;

    /** @param Closure(Request): array{0: Response|TransportException, 1: float} $handler response and delay */
    public function __construct(private readonly Closure $handler, private readonly FakeClock $clock) {}

    public function supportsAsync(): bool
    {
        return true;
    }

    public function start(Request $request): int
    {
        [$result, $delay] = ($this->handler)($request);
        $ticket = ++$this->next;
        $path = (string) parse_url($request->url, PHP_URL_PATH);
        $this->flying[$ticket] = ['at' => $this->clock->monotonic() + $delay, 'result' => $result instanceof Response ? $result->withRequest($request) : $result, 'path' => $path];
        $this->starts[] = ['url' => $request->url, 'path' => $path, 'at' => $this->clock->monotonic(), 'timeout' => $request->timeout, 'connectTimeout' => $request->connectTimeout];
        $this->maxConcurrent = max($this->maxConcurrent, count($this->flying));

        return $ticket;
    }

    public function poll(float $timeout): array
    {
        if ($this->flying === []) {
            return [];
        }
        $now = $this->clock->monotonic();
        $earliest = min(array_column($this->flying, 'at'));
        if ($earliest > $now + $timeout) {
            $this->clock->advance($timeout);

            return [];
        }
        $this->clock->advance(max(0.0, $earliest - $now));
        $now = $this->clock->monotonic();
        $done = [];
        foreach ($this->flying as $ticket => $f) {
            if ($f['at'] <= $now + 1e-9) {
                $done[$ticket] = $f['result'];
                $this->completions[] = ['path' => $f['path'], 'at' => $now];
                unset($this->flying[$ticket]);
            }
        }

        return $done;
    }

    public function send(Request $request): Response
    {
        [$result, $delay] = ($this->handler)($request);
        $this->starts[] = ['url' => $request->url, 'path' => (string) parse_url($request->url, PHP_URL_PATH), 'at' => $this->clock->monotonic(), 'timeout' => $request->timeout, 'connectTimeout' => $request->connectTimeout];
        $this->clock->advance($delay);
        if ($result instanceof TransportException) {
            throw $result;
        }

        return $result->withRequest($request);
    }

    public function sendConcurrently(array $requests, int $maxInFlight): array
    {
        $out = [];
        foreach ($requests as $request) {
            try {
                $out[] = $this->send($request);
            } catch (TransportException $e) {
                $out[] = $e;
            }
        }

        return $out;
    }

    /** @return list<float> start times of requests to a path */
    public function startedAt(string $path): array
    {
        return array_values(array_map(static fn(array $s): float => $s['at'], array_filter($this->starts, static fn(array $s): bool => $s['path'] === $path)));
    }
}
