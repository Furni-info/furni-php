<?php

declare(strict_types=1);

namespace Furni\Events;

use Furni\Cache\CacheStatus;

/**
 * One **logical** request produced a response: served by the cache, answered by the server (after
 * any retries), or shared from an identical request already in flight. It corresponds to exactly
 * one step of the operation's `execution()` report.
 *
 * A response with an error status (404, a 429 that was not retried) is still a response: the SDK
 * turns it into an exception afterwards. What cost what:
 * - `cache` Hit: nothing was dispatched (`dispatched` 0, `cost` 0);
 * - `coalesced`: another caller's request was shared (`dispatched` 0, `cost` 0, `sharedRequestId`);
 * - otherwise `dispatched` attempts were sent (retries included; a revalidation's 304 counts), and
 *   `cost` sums the costs they reported, null when none was reported.
 */
final readonly class RequestFinished extends Event
{
    public function __construct(
        string $call,
        ?string $operation,
        string $method,
        string $url,
        public int $status,
        public CacheStatus $cache,
        /** Attempts this request sent itself. */
        public int $dispatched,
        public ?int $cost,
        public bool $coalesced,
        /** The final response's X-Request-Id (for a cache hit: the stored representation's). */
        public ?string $requestId,
        /** The leader's X-Request-Id, when this request joined one in flight. */
        public ?string $sharedRequestId,
        /** Wall time of the logical request, waits included (SDK monotonic clock). */
        public float $durationMs,
    ) {
        parent::__construct($call, $operation, $method, $url);
    }

    /** Retries: attempts beyond the first (0 for hits and joins). */
    public function retries(): int
    {
        return max(0, $this->dispatched - 1);
    }

    public static function name(): string
    {
        return 'request.finished';
    }

    public function toArray(): array
    {
        return [
            ...parent::toArray(),
            'status' => $this->status,
            'cache' => $this->cache->value,
            'dispatched' => $this->dispatched,
            'retries' => $this->retries(),
            'cost' => $this->cost,
            'coalesced' => $this->coalesced,
            'requestId' => $this->requestId,
            'sharedRequestId' => $this->sharedRequestId,
            'durationMs' => $this->durationMs,
        ];
    }
}
