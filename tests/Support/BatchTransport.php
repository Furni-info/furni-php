<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use Closure;
use Furni\Exceptions\TransportException;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\Transport;

/**
 * A scripted transport that records how requests were dispatched: every concurrent batch (which
 * requests went out together, and with which maxInFlight) and every single send. It can complete
 * a batch in reverse order, to prove results are still delivered in request order.
 */
final class BatchTransport implements Transport
{
    /** @var list<list<string>> request URLs per concurrent batch */
    public array $batches = [];

    /** @var list<int> maxInFlight given per batch */
    public array $limits = [];

    /** @var list<string> URLs sent one at a time (outside any scheduler task) */
    public array $singles = [];

    public bool $reverseCompletion = false;

    /** @var list<array{request: Request, at: float}> every dispatched request, with the clock at dispatch */
    public array $dispatchedRequests = [];

    /** A clock to read at dispatch time (optional). */
    public ?\Furni\Support\Clock $clock = null;

    /** @param Closure(Request): (Response|TransportException) $handler */
    public function __construct(private readonly Closure $handler) {}

    public function send(Request $request): Response
    {
        $this->singles[] = $request->url;
        $this->dispatchedRequests[] = ['request' => $request, 'at' => $this->clock?->monotonic() ?? 0.0];
        $result = ($this->handler)($request);
        if ($result instanceof TransportException) {
            throw $result;
        }

        return $result->withRequest($request);
    }

    public function sendConcurrently(array $requests, int $maxInFlight): array
    {
        $this->batches[] = array_map(static fn(Request $r): string => $r->url, $requests);
        foreach ($requests as $request) {
            $this->dispatchedRequests[] = ['request' => $request, 'at' => $this->clock?->monotonic() ?? 0.0];
        }
        $this->limits[] = $maxInFlight;
        $order = array_keys($requests);
        if ($this->reverseCompletion) {
            $order = array_reverse($order);
        }
        $results = [];
        foreach ($order as $i) {
            $result = ($this->handler)($requests[$i]);
            $results[$i] = $result instanceof Response ? $result->withRequest($requests[$i]) : $result;
        }
        ksort($results);

        return array_values($results);
    }

    public function dispatched(): int
    {
        return count($this->singles) + array_sum(array_map('count', $this->batches));
    }

    /** @return list<string> every dispatched URL, in dispatch order */
    public function all(): array
    {
        return [...$this->singles, ...array_merge(...($this->batches === [] ? [[]] : $this->batches))];
    }
}
