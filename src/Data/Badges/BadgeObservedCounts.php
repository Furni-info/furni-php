<?php

declare(strict_types=1);

namespace Furni\Data\Badges;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * What Furni.info observed of a badge on one hotel, counting only the players whose full badge set
 * it has collected: a subset, never the hotel's total (Habbo's is `officialOwnerCount`).
 */
final readonly class BadgeObservedCounts
{
    public function __construct(
        public int $ownerCount,
        /** The first player we saw holding it, not its release. */
        public ?DateTimeImmutable $firstSeenAt,
        /** The last time we first saw it on a player, bounded by how often badge sets are collected. */
        public ?DateTimeImmutable $lastFirstSightingAt,
        public int $earners30d,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('owner_count'), $r->nullableTimestamp('first_seen_at'), $r->nullableTimestamp('last_first_sighting_at'), $r->int('earners_30d'));
    }
}
