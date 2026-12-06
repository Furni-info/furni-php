<?php

declare(strict_types=1);

namespace Furni\RateLimit;

use DateTimeImmutable;

/**
 * One rate-limit layer (`burst`, `ip`, `daily`, `streams`, `upstream`, …) as the server last
 * described it: its policy (`RateLimit-Policy`: quota `q` over window `w`) and its state
 * (`RateLimit`: remaining `r`, seconds to reset `t`). Either half may be absent.
 *
 * Quotas are in **cost units**, not requests: Furni.info charges weighted costs.
 */
final readonly class RateLimitLayer
{
    /**
     * @param array<string, int|float|string|bool> $extra parameters this SDK version does not model
     */
    public function __construct(
        public string $name,
        public ?int $limit,
        public ?int $windowSeconds,
        public ?int $remaining,
        public ?int $resetSeconds,
        public DateTimeImmutable $observedAt,
        public array $extra = [],
        /** When the request that carried this observation was dispatched (null: unknown). */
        public ?DateTimeImmutable $sentAt = null,
    ) {}

    /**
     * Refill rate implied by the policy, in cost units per second (quota / window). Null when the
     * window is unknown or zero (a zero window marks a concurrency limit such as `streams`).
     */
    public function refillPerSecond(): ?float
    {
        return $this->limit === null || $this->windowSeconds === null || $this->windowSeconds <= 0
            ? null
            : $this->limit / $this->windowSeconds;
    }

    public function resetsAt(): ?DateTimeImmutable
    {
        if ($this->resetSeconds === null) {
            return null;
        }
        // modify() is typed |false on PHP 8.2.
        $at = $this->observedAt->modify("+{$this->resetSeconds} seconds");

        return $at === false ? null : $at;
    }

    /**
     * Merges another observation of the same layer: newer values win, missing ones are kept.
     *
     * Out of order: responses to concurrent requests can arrive in any order. An observation from a
     * request dispatched **no later** than the one already held describes an older or equal server
     * state, so it may only **lower** `remaining`, never raise it: a stale observation can never
     * manufacture budget.
     */
    public function mergedWith(self $newer): self
    {
        $stale = $newer->sentAt !== null && $this->sentAt !== null && $newer->sentAt <= $this->sentAt;
        if ($stale) {
            if ($newer->remaining === null || ($this->remaining !== null && $newer->remaining >= $this->remaining)) {
                return $this; // older news, no lower: nothing changes
            }
            // Lower: adopt it, dated as late as either observation (refill is then estimated conservatively).
            return new self(
                $this->name,
                $this->limit ?? $newer->limit,
                $this->windowSeconds ?? $newer->windowSeconds,
                $newer->remaining,
                $this->resetSeconds ?? $newer->resetSeconds,
                max($this->observedAt, $newer->observedAt),
                $this->extra + $newer->extra,
                $this->sentAt,
            );
        }

        return new self(
            $this->name,
            $newer->limit ?? $this->limit,
            $newer->windowSeconds ?? $this->windowSeconds,
            $newer->remaining ?? $this->remaining,
            $newer->resetSeconds ?? $this->resetSeconds,
            $newer->observedAt,
            $newer->extra + $this->extra,
            $newer->sentAt ?? $this->sentAt,
        );
    }
}
