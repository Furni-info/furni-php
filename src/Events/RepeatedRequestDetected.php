<?php

declare(strict_types=1);

namespace Furni\Events;

/**
 * The opt-in repeated-request diagnostic ({@see \Furni\Diagnostics\RepeatedRequests}): the same
 * uncacheable request was sent more than `threshold` times within `windowSeconds`. Usually a loop
 * calling `find()` on the same missing item, or reading `/meta/quota` for every row.
 *
 * Diagnostics only: nothing was suppressed, deduplicated or delayed. `callSite` is the first
 * `file:line` outside the SDK on the stack of the request that crossed the threshold (null when
 * none could be found).
 */
final readonly class RepeatedRequestDetected extends Event
{
    public function __construct(
        string $call,
        ?string $operation,
        string $method,
        string $url,
        /** Logical requests sent in the window, this one included. */
        public int $count,
        public int $threshold,
        public float $windowSeconds,
        public ?string $callSite,
    ) {
        parent::__construct($call, $operation, $method, $url);
    }

    public static function name(): string
    {
        return 'debug.repeated-request';
    }

    public function toArray(): array
    {
        return [...parent::toArray(), 'count' => $this->count, 'threshold' => $this->threshold, 'windowSeconds' => $this->windowSeconds, 'callSite' => $this->callSite];
    }
}
