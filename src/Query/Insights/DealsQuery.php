<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\Deal;
use Furni\Enums\DealConfidence;
use Furni\Enums\DealSort;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `$client->hotel(…)->market()->deals()`: items listed well under their recent reference price, with
 * the inputs behind each verdict (`Deal`). Page sizes 1–200 (default 50). Cost 2 per request.
 *
 * - `meta()->availability` is `complete: false` (`history-acquisition-unverified`) when a closed day in the
 *   30-day input window lacks a verified acquisition record; `known_empty` (`no-deals-match`); `stale`
 *   (`insight-not-refreshed`). `meta()->population` is `acquired_items` (scope as the server states it).
 *
 * @extends PaginatedQuery<Deal>
 */
final class DealsQuery extends PaginatedQuery
{
    /**
     * Narrows the board; calls merge, null means "not set" (the server's defaults: a discount of at
     * least 0.2, confidence medium or better). The server answers 400 for a value out of its range.
     *
     * @param float|int|null          $minDiscount   0 to 0.95: `1 − currentPrice / referencePrice`
     * @param DealConfidence|string|null $minConfidence
     * @param int|null                $minPrice      on `currentPrice`
     * @param int|null                $maxPrice
     */
    public function filter(float|int|null $minDiscount = null, DealConfidence|string|null $minConfidence = null, ?string $category = null, ?int $minPrice = null, ?int $maxPrice = null): static
    {
        return $this->filtered([
            'min_discount' => $minDiscount,
            'min_confidence' => $minConfidence instanceof DealConfidence ? $minConfidence->value : $minConfidence,
            'category' => $category,
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
        ]);
    }

    /** Orders the board: `DealSort::…` or the wire form; the default is the biggest discount first. */
    public function sortBy(DealSort|string $sort): static
    {
        $wire = $sort instanceof DealSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('insights.deals'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedDealsQuery
    {
        return new BoundedDealsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<Deal>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 200 per request as you iterate.
     *
     * @return Stream<Deal>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?Deal
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Deal
    {
        return Deal::fromReader($r);
    }
}
