<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use DateTimeImmutable;
use Furni\Enums\PopularityLabel;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * How widely one item is owned and worn on a hotel. `ownerCount` is the Habbos ever seen owning it
 * (distinct players across all its sets; some have since sold or deleted it), never a per-set sum;
 * `wearerCount` (distinct players, never more than `ownerCount` at one generation) uses each player's last observed figure; `ownerCount` is exact at the daily recount while `wearerCount` recomputes every 15 minutes, so a first-time wearer can show in the second first. Both are relative to the tracked
 * population (`meta()->population`), and so are `ownerShare` and `oneIn`.
 */
final readonly class Popularity
{
    public function __construct(
        public Hotel $hotel,
        public int $ownerCount,
        public int $wearerCount,
        public float $ownerShare,
        /** "one in N" tracked players owns it, from the unrounded counts (half away from zero); null when `ownerCount` is 0. */
        public ?int $oneIn,
        /** Its rank within its part type, `of` items. */
        public int $rank,
        public int $of,
        public PopularityLabel $label,
        public ?PopularityTrend $trend,
        public DateTimeImmutable $computedAt,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $trend = $r->nullableObject('trend');

        return new self(
            hotel: $r->enum('hotel', Hotel::class),
            ownerCount: $r->int('owner_count'),
            wearerCount: $r->int('wearer_count'),
            ownerShare: $r->float('owner_share'),
            oneIn: $r->nullableInt('one_in'),
            rank: $r->int('rank'),
            of: $r->int('of'),
            label: $r->enum('label', PopularityLabel::class),
            trend: $trend === null ? null : PopularityTrend::fromReader($trend),
            computedAt: $r->timestamp('computed_at'),
        );
    }
}
