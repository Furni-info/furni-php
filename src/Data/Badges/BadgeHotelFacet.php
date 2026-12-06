<?php

declare(strict_types=1);

namespace Furni\Data\Badges;

use Furni\Enums\RarityTier;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Freshness;

/**
 * A badge on one hotel: Habbo's own owner count and the rarity stamped from it, and what Furni.info
 * observed. The official count has its own `freshness` (rechecked every 7–30 days).
 */
final readonly class BadgeHotelFacet
{
    public function __construct(
        public Hotel $hotel,
        /** Habbo's number; null when never fetched. */
        public ?int $officialOwnerCount,
        /** Stamped from the official count only; null when that was never fetched or when the published count is 0 (no tier is claimed for a badge nobody is published as holding;). */
        public ?RarityTier $rarityTier,
        public BadgeObservedCounts $observed,
        public Freshness $freshness,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            hotel: $r->enum('hotel', Hotel::class),
            officialOwnerCount: $r->nullableInt('official_owner_count'),
            rarityTier: $r->nullableEnum('rarity_tier', RarityTier::class),
            observed: BadgeObservedCounts::fromReader($r->object('observed')),
            freshness: Freshness::fromReader($r->object('freshness')),
        );
    }
}
