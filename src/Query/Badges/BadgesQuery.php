<?php

declare(strict_types=1);

namespace Furni\Query\Badges;

use Furni\BadgeSort;
use Furni\Data\Badges\BadgeSummary;
use Furni\Query\PaginatedQuery;

/**
 * `$client->badges()`: every badge code with its art and the hotels it exists on (no counts).
 * Counts, rarity and the count sorts need a hotel: `$client->hotel(…)->badges()`, which has them.
 *
 * @extends PaginatedQuery<BadgeSummary>
 */
final class BadgesQuery extends PaginatedQuery
{
    use BadgeListing;

    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param string|null $q           a substring of the code or name
     * @param bool|null   $achievement achievement badges only (true) or none of them (false)
     */
    public function filter(?string $q = null, ?bool $achievement = null): static
    {
        return $this->filtered(['q' => $q, 'achievement' => $achievement]);
    }

    /** Orders the list; the count sorts are on `$client->hotel(…)->badges()`. */
    public function sortBy(BadgeSort $sort): static
    {
        return $this->withSpec($this->spec->withSort($sort->value));
    }
}
