<?php

declare(strict_types=1);

namespace Furni\RateLimit;

use Furni\Support\Clock;

/**
 * Estimates the burst bucket (a token bucket measured in cost units) from the last authoritative
 * `RateLimit`/`RateLimit-Policy` observation, and how long to wait before spending a given cost.
 *
 * It is a courtesy estimate: other processes share the same key, so it can only ever be
 * optimistic or pessimistic, never exact. The server's 429 is final, and only the `burst` layer is
 * paced: daily and upstream exhaustion are never waited for.
 *
 * **Reservations.** Requests dispatched but not yet reflected in any response reserve their
 * (learned or default) cost, so concurrent work cannot all spend the same remaining budget. A
 * reservation is released when its response arrives, at which point the response's own headers
 * describe the budget.
 *
 * The scheduler uses it for concurrent work (relations, `concurrently()`); single sequential calls
 * are never delayed pre-emptively.
 *
 * @internal
 */
final class BudgetPacer
{
    private float $reserved = 0.0;

    public function __construct(
        private readonly RateLimitState $state,
        private readonly Clock $clock,
        private readonly string $layer = 'burst',
    ) {}

    /** Cost units held by requests in flight (dispatched, not yet answered). */
    public function reserved(): float
    {
        return $this->reserved;
    }

    public function reserve(float $cost): void
    {
        $this->reserved += max(0.0, $cost);
    }

    public function release(float $cost): void
    {
        $this->reserved = max(0.0, $this->reserved - max(0.0, $cost));
    }

    /** Estimated cost units available now (minus reservations), or null when nothing is known yet. */
    public function available(): ?float
    {
        $layer = $this->state->layer($this->layer);
        if ($layer === null || $layer->remaining === null) {
            return null;
        }
        $refill = $layer->refillPerSecond() ?? 0.0;
        $elapsed = max(0.0, (float) $this->clock->now()->format('U.u') - (float) $layer->observedAt->format('U.u'));
        $estimate = $layer->remaining + $elapsed * $refill;

        $estimate = $layer->limit === null ? $estimate : min((float) $layer->limit, $estimate);

        return $estimate - $this->reserved;
    }

    /**
     * Seconds to wait before spending `$cost` units. Zero when enough is (estimated to be)
     * available, or when nothing is known. A cost larger than the whole bucket waits for a full
     * bucket and no longer: the server decides the rest.
     */
    public function delayFor(int $cost): float
    {
        $available = $this->available();
        $layer = $this->state->layer($this->layer);
        if ($available === null || $layer === null) {
            return 0.0;
        }
        $needed = $layer->limit === null ? (float) $cost : min((float) $cost, (float) $layer->limit);
        if ($available >= $needed) {
            return 0.0;
        }
        $refill = $layer->refillPerSecond();
        if ($refill === null || $refill <= 0.0) {
            return 0.0;
        }

        return ($needed - $available) / $refill;
    }
}
