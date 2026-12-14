<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use Furni\Hydration\Reader;

/**
 * The limits enforced on the key. Only enforced limits appear.
 *
 * `dailyRequests` is the key's effective daily number: the smallest of `accountDailyRequests` (the
 * account's pool), `appDailyCap` (the owner's cap on the app; null when none) and
 * `publishableDailyRequests` (publishable keys only; null for a secret key).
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
        /** The account's daily pool, shared by its apps; null when the server does not state it. Since 1.0.0-beta.2. */
        public ?int $accountDailyRequests = null,
        /** The owner's per-app cap on the pool; null: no cap is set. Since 1.0.0-beta.2. */
        public ?int $appDailyCap = null,
        /** The daily budget of the app's publishable keys; null for a secret key. Since 1.0.0-beta.2. */
        public ?int $publishableDailyRequests = null,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->int('burst_capacity'), $r->float('burst_refill_per_s'), $r->int('daily_requests'), $r->has('streams') ? $r->int('streams') : 0, $r->int('upstream_daily'), $r->nullableInt('stored_rooms'), $r->has('account_daily_requests') ? $r->nullableInt('account_daily_requests') : null, $r->has('app_daily_cap') ? $r->nullableInt('app_daily_cap') : null, $r->has('publishable_daily_requests') ? $r->nullableInt('publishable_daily_requests') : null);
    }
}
