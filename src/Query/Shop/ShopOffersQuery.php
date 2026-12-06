<?php

declare(strict_types=1);

namespace Furni\Query\Shop;

use Furni\Data\Shop\ShopOffer;
use Furni\Enums\ShopCurrency;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\ShopOfferSort;

/**
 * `->shop()->offers()`: purchasable offers as last observed (NL; six-hourly, so an offer added and
 * removed between two observations is never seen). No match is `known_empty` (`no-offers-match`).
 *
 * Page sizes 1–500 (default 100). Cost 1 per request.
 *
 * @extends PaginatedQuery<ShopOffer>
 */
final class ShopOffersQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param string|null              $classname offers whose products include this item
     * @param ShopCurrency|string|null $currency  `Credits`: credits with no points; the others match the points type
     * @param int|null                 $club      the maximum club level (0–2)
     * @param int|null                 $pageId    offers listed on this page (of the latest publication)
     */
    public function filter(?string $classname = null, ShopCurrency|string|null $currency = null, ?int $club = null, ?bool $limited = null, ?int $pageId = null): static
    {
        return $this->filtered(['classname' => $classname, 'currency' => $currency instanceof ShopCurrency ? $currency->value : $currency, 'club' => $club, 'limited' => $limited, 'page_id' => $pageId]);
    }

    /** Orders the list: `ShopOfferSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(ShopOfferSort|string $sort): static
    {
        $wire = $sort instanceof ShopOfferSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('shop.offers'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedShopOffersQuery
    {
        return new BoundedShopOffersQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–500; omitted: the server's default (100)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<ShopOffer>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 500 per request as you iterate.
     *
     * @return Stream<ShopOffer>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?ShopOffer
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): ShopOffer
    {
        return ShopOffer::fromReader($r);
    }
}
