<?php

declare(strict_types=1);

namespace Furni\RateLimit;

use DateTimeImmutable;

/**
 * The client's last-known rate-limit picture, updated from every response. Reading it never makes
 * a request; for the authoritative picture call `$client->meta()->quota()->get()`.
 *
 * ```php
 * $client->rateLimits->layer('burst')?->remaining;
 * $client->rateLimits->isAuthoritative();
 * ```
 *
 * The estimate is per client. Several PHP processes sharing one API key share one server budget,
 * so the server's 429 always wins.
 */
final class RateLimitState
{
    /** @var array<string, RateLimitLayer> */
    private array $layers = [];

    private ?RateLimitSnapshot $last = null;

    private ?DateTimeImmutable $lastSeenAt = null;

    private bool $lastWasAuthoritative = true;

    /** @internal */
    public function observe(RateLimitSnapshot $snapshot): void
    {
        $this->lastSeenAt = $snapshot->observedAt;
        if (! $snapshot->hasLimits()) {
            return;
        }
        $this->lastWasAuthoritative = $snapshot->authoritative;
        if (! $snapshot->authoritative) {
            // Another caller's headers from a shared cache: noted, never merged.
            return;
        }
        $this->last = $snapshot;
        foreach ($snapshot->layers as $name => $layer) {
            $this->layers[$name] = isset($this->layers[$name]) ? $this->layers[$name]->mergedWith($layer) : $layer;
        }
    }

    public function layer(string $name): ?RateLimitLayer
    {
        return $this->layers[$name] ?? null;
    }

    /** @return array<string, RateLimitLayer> */
    public function layers(): array
    {
        return $this->layers;
    }

    /** The newest authoritative snapshot, or null before any keyed response. */
    public function lastSnapshot(): ?RateLimitSnapshot
    {
        return $this->last;
    }

    /** When the SDK last saw any response. */
    public function lastSeenAt(): ?DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    /** When the state last changed from an authoritative (origin) response. */
    public function observedAt(): ?DateTimeImmutable
    {
        return $this->last?->observedAt;
    }

    /** False when the most recent response describing limits came from a shared cache. */
    public function isAuthoritative(): bool
    {
        return $this->lastWasAuthoritative;
    }

    /** True when the server reported its quota store as degraded (smaller fallback limits). */
    public function isDegraded(): bool
    {
        return $this->last !== null && $this->last->degraded;
    }
}
