<?php

declare(strict_types=1);

namespace Furni\Cache;

use DateTimeImmutable;

/**
 * What the SDK's local cache did for one response: `$result->response()->cache()`.
 *
 * This describes **this app's copy**, never the data. When Furni.info observed the data is
 * `$result->meta()->freshness->asOf`; a representation served from cache is exactly as old as its
 * `asOf` says, however recently it was stored.
 */
final readonly class CacheInfo
{
    public function __construct(
        public CacheStatus $status,
        /** When this app first stored the representation (null when nothing is stored). */
        public ?DateTimeImmutable $storedAt = null,
        /** When the server last confirmed it: the 200 that delivered it, or the latest 304. */
        public ?DateTimeImmutable $validatedAt = null,
        /** Until when it is served without asking the server. */
        public ?DateTimeImmutable $freshUntil = null,
        /**
         * Its HTTP age in whole seconds (RFC 9111 section 4.2.3 `current_age`): the server-reported `Age`
         * (or the apparent age from `Date`, when larger) plus the response delay and the time held here.
         */
        public ?int $ageSeconds = null,
    ) {}

    /** @internal */
    public static function forEntry(CacheStatus $status, CachedResponse $entry, DateTimeImmutable $now): self
    {
        return new self($status, $entry->storedAt, $entry->validatedAt, $entry->freshUntil, $entry->ageSeconds($now));
    }

    /** Whether the response was served locally, without a request. */
    public function isHit(): bool
    {
        return $this->status === CacheStatus::Hit;
    }
}
