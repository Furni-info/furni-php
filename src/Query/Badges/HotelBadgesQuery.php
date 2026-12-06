<?php

declare(strict_types=1);

namespace Furni\Query\Badges;

use Furni\BadgeSort;
use Furni\Data\Badges\BadgeSummary;
use Furni\Enums\RarityTier;
use Furni\HotelBadgeSort;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;

/**
 * `$client->hotel(…)->badges()`: the hotel's badges, each with its `facet` there (Habbo's owner
 * count and rarity, and what Furni.info observed of fully collected players), so the count filters
 * and sorts exist here only.
 *
 * @extends PaginatedQuery<BadgeSummary>
 */
final class HotelBadgesQuery extends PaginatedQuery
{
    use BadgeListing;

    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param string|null            $q           a substring of the code or name
     * @param bool|null              $achievement achievement badges only (true) or none of them (false)
     * @param RarityTier|string|null $rarity      one tier (stamped from the official count)
     */
    public function filter(?string $q = null, ?bool $achievement = null, RarityTier|string|null $rarity = null): static
    {
        return $this->filtered(['q' => $q, 'achievement' => $achievement, 'rarity' => $rarity instanceof RarityTier ? $rarity->value : $rarity]);
    }

    /** Orders the list: `HotelBadgeSort::…` (or a `BadgeSort`), or the wire form; undocumented sorts fail here. */
    public function sortBy(HotelBadgeSort|BadgeSort|string $sort): static
    {
        $wire = is_string($sort) ? $sort : $sort->value;
        ParamSerializer::serialize(Operations::get('badges.index'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** One badge on this hotel: its owner sample (no request until a terminal). */
    public function item(string $code): BadgeScope
    {
        return new BadgeScope($this->context, $code);
    }
}
