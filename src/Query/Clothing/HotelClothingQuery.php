<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Query\QuerySpec;

/**
 * `$client->hotel(…)->clothing()`: the hotel's wearables, and their wear statistics there, which
 * exist on a hotel only: `item($cn)` (popularity, colourways, wearers) and `popular()`.
 */
final class HotelClothingQuery extends ClothingQuery
{
    /** One item's statistics on this hotel. Getting it makes no request. */
    public function item(string $classname): ClothingStatsScope
    {
        return new ClothingStatsScope($this->context, $classname);
    }

    /** The hotel's most-worn (or most-owned) items, optionally per part type (cost 2 per page). */
    public function popular(): PopularClothingQuery
    {
        return new PopularClothingQuery($this->context, new QuerySpec('clothing.popular'));
    }
}
