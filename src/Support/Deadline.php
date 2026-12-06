<?php

declare(strict_types=1);

namespace Furni\Support;

/**
 * The wall-clock budget of one terminal operation. Enforced before every attempt: nothing is
 * dispatched once it is exhausted, every attempt's timeouts are capped to what is left, and no
 * retry wait is started unless an attempt can still follow it.
 *
 * @internal
 */
final class Deadline
{
    /**
     * Less than this is exhausted. Sub-millisecond timeouts must never be sent: curl rounds them to
     * zero milliseconds, which means "no timeout at all".
     */
    public const EXHAUSTED_BELOW = 0.001;

    /** A retry wait must leave at least this much time for the attempt that follows it. */
    public const MIN_ATTEMPT = 0.05;

    private function __construct(
        private readonly Clock $clock,
        private readonly ?float $at,
        private readonly ?float $budget,
    ) {}

    public static function none(Clock $clock): self
    {
        return new self($clock, null, null);
    }

    public static function after(Clock $clock, ?float $seconds): self
    {
        return new self($clock, $seconds === null ? null : $clock->monotonic() + $seconds, $seconds);
    }

    public function isUnbounded(): bool
    {
        return $this->at === null;
    }

    /** The whole budget in seconds, or null when unbounded. */
    public function budget(): ?float
    {
        return $this->budget;
    }

    /** Seconds left, or null when unbounded. Never negative. */
    public function remaining(): ?float
    {
        return $this->at === null ? null : max(0.0, $this->at - $this->clock->monotonic());
    }

    public function isExhausted(): bool
    {
        $remaining = $this->remaining();

        return $remaining !== null && $remaining < self::EXHAUSTED_BELOW;
    }

    /** Whether a wait of this length would still leave time for an attempt after it. */
    public function allows(float $wait): bool
    {
        $remaining = $this->remaining();

        return $remaining === null || $remaining - $wait >= self::MIN_ATTEMPT;
    }

    /** A timeout capped to the time left (unchanged when unbounded). */
    public function cap(?float $timeout): ?float
    {
        $remaining = $this->remaining();
        if ($remaining === null) {
            return $timeout;
        }

        return $timeout === null ? $remaining : min($timeout, $remaining);
    }
}
