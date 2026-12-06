<?php

declare(strict_types=1);

namespace Furni\Query\Shop;

use Furni\Data\Shop\ShopPresenceInterval;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\ShopHistorySort;

/**
 * `->shop()->history($classname)`: when an item appeared in and left the catalogue, at what price,
 * since collection began (2026-05-01; intermittent before 2026-08-04). The key is the furni's
 * classname, and an offer selling several furni shows up under each (`amount` says how many of it). Never listed is `known_empty`
 * (`never-in-shop-since-tracking`).
 *
 * Page sizes 1–200 (default 50). Cost 1 per request.
 *
 * @extends PaginatedQuery<ShopPresenceInterval>
 */
final class ShopHistoryQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param bool|null $open only intervals still open
     */
    public function filter(?bool $open = null): static
    {
        return $this->filtered(['open' => $open]);
    }

    /** Orders the list: `ShopHistorySort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(ShopHistorySort|string $sort): static
    {
        $wire = $sort instanceof ShopHistorySort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('shop.history'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedShopHistoryQuery
    {
        return new BoundedShopHistoryQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<ShopPresenceInterval>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 200 per request as you iterate.
     *
     * @return Stream<ShopPresenceInterval>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?ShopPresenceInterval
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): ShopPresenceInterval
    {
        return ShopPresenceInterval::fromReader($r);
    }
}
