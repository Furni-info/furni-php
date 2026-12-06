<?php

declare(strict_types=1);

namespace Furni\Query\Shop;

use Furni\Data\Shop\ShopLimited;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\ShopLimitedSort;

/**
 * `->shop()->limited()`: limited-edition offers in the catalogue, with counters as of the last
 * observation (up to six hours old: a sell-out inside the window shows the previous count).
 * None is `known_empty` (`no-limited-offers`).
 *
 * Page sizes 1–500 (default 100). Cost 1 per request.
 *
 * @extends PaginatedQuery<ShopLimited>
 */
final class ShopLimitedQuery extends PaginatedQuery
{
    /** Orders the list: `ShopLimitedSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(ShopLimitedSort|string $sort): static
    {
        $wire = $sort instanceof ShopLimitedSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('shop.limited'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedShopLimitedQuery
    {
        return new BoundedShopLimitedQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–500; omitted: the server's default (100)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<ShopLimited>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 500 per request as you iterate.
     *
     * @return Stream<ShopLimited>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?ShopLimited
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): ShopLimited
    {
        return ShopLimited::fromReader($r);
    }
}
