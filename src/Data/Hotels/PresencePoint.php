<?php

declare(strict_types=1);

namespace Furni\Data\Hotels;

use DateTimeImmutable;
use Furni\Enums\AsOfKind;
use Furni\Hydration\Reader;
use Furni\Meta\Freshness;

/**
 * One bucket of a hotel's presence series (`/presence/history`), ascending by `bucketStart`.
 *
 * The series is dense: every bucket of the range is served, and a bucket with no data has
 * `samples` 0 and every series field null. Gaps are unmarked at the source, so `samples` below the
 * nominal count for the grain (about 3 + 1 at 5 minutes, 30 + 12 an hour, 720 + 288 a day) is the
 * only sign of a collection gap. None of the three counts is "the number of players online";
 * together they bound it.
 */
final readonly class PresencePoint
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public DateTimeImmutable $bucketStart,
        /** The bucket width in seconds (60, 300, 3600, 86400). */
        public int $bucketSeconds,
        /** Mean occupancy of open public rooms; null when no room-floor sample fell in the bucket. */
        public ?int $openFloor,
        /** The same with locked rooms, where the hotel sums them. */
        public ?int $allRooms,
        /** Mean confirmed-online count; null when no presence sample fell in the bucket. */
        public ?int $confirmed,
        /** Mean capture–recapture estimate; null when none was published (never zero). */
        public ?int $estimated,
        /** Raw samples of both series folded into the bucket. */
        public int $samples,
        public Freshness $freshness,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            bucketStart: $r->timestamp('bucket_start'),
            bucketSeconds: $r->int('bucket_s'),
            openFloor: $r->nullableInt('open_floor'),
            allRooms: $r->nullableInt('all_rooms'),
            confirmed: $r->nullableInt('confirmed'),
            estimated: $r->nullableInt('estimated'),
            samples: $r->int('samples'),
            freshness: Freshness::fromReader($r->object('freshness')),
            raw: $r->data(),
        );
    }

    /**
     * The bucket's means are not final yet: `observed` until a later sample confirms it `closed`.
     * Normally the bucket has not ended, but one that just ended stays open for a few minutes
     * (under 10 normally, longer while collectors are down;): not an error.
     */
    public function isOpen(): bool
    {
        return $this->freshness->asOfKind === AsOfKind::Observed;
    }

    /** No sample of either series fell in the bucket. */
    public function isEmpty(): bool
    {
        return $this->samples === 0;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
