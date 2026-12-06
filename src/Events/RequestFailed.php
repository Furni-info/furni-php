<?php

declare(strict_types=1);

namespace Furni\Events;

/**
 * One **logical** request ended without a usable response: the server was unreachable after the
 * profile's retries, the wall budget ran out, an API key was missing, a 304 could not be paired
 * with a stored copy… The exception the caller receives is named in `error`.
 *
 * `dispatched` counts the attempts that were actually sent (0 when the request failed before any,
 * e.g. a missing key); `cost` sums what they reported (0 when nothing was sent, null when attempts
 * were sent and none reported a cost). `status` is the last HTTP status, when there was one.
 */
final readonly class RequestFailed extends Event
{
    public function __construct(
        string $call,
        ?string $operation,
        string $method,
        string $url,
        /** The exception's class without namespace, e.g. `TransportException`. */
        public string $error,
        /** Its message, scrubbed of secrets. */
        public string $message,
        public ?int $status,
        public int $dispatched,
        public ?int $cost,
        public float $durationMs,
    ) {
        parent::__construct($call, $operation, $method, $url);
    }

    public static function name(): string
    {
        return 'request.failed';
    }

    public function toArray(): array
    {
        return [...parent::toArray(), 'error' => $this->error, 'message' => $this->message, 'status' => $this->status, 'dispatched' => $this->dispatched, 'cost' => $this->cost, 'durationMs' => $this->durationMs];
    }
}
