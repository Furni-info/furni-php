<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use Furni\Hydration\Reader;

/**
 * The limits enforced on the key. Only enforced limits appear.
 *
 * Note on `dailyRequests`: the server enforces the daily budget against the summed *cost* of
 * requests (see item 2; clarification requested from Planning). To know what is left
 * today, read `$client->rateLimits->layer('daily')->remaining` rather than subtracting
 * `usageToday->requests` from this number.
 */
final readonly class QuotaLimits
{
    public function __construct(
        public int $burstCapacity,
        public float $burstRefillPerSecond,
        public int $dailyRequests,
        /** Concurrent streams; 0 when the server states none (the SSE streams left V1, and the field with them). */
        public int $streams,
        public int $upstreamDaily,
        /** Composed rooms the key may keep stored; null: not enforced. */
        public ?int $storedRooms = null,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->int('burst_capacity'), $r->float('burst_refill_per_s'), $r->int('daily_requests'), $r->has('streams') ? $r->int('streams') : 0, $r->int('upstream_daily'), $r->nullableInt('stored_rooms'));
    }
}
