<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\PriceRow;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Market\Watermark;
use Furni\Results\Page;
use InvalidArgumentException;

/**
 * `$client->hotel(Hotel::NL)->market()->prices()`: the price head of every item ever priced on the
 * hotel, each with its `state` and its own freshness. One walk replaces polling items one by one.
 *
 * ```php
 * $prices = $client->hotel(Hotel::NL)->market()->prices();
 * $page   = $prices->filter(state: PriceState::Priced)->sortBy(PriceSort::CurrentPriceDesc)->page(limit: 50);
 * foreach ($prices->stream() as $row) {                       // every head, 1000 per request
 *     $row->classname(); $row->head->state;
 * }
 * ```
 *
 * - `meta()->availability` is `stale` (`price-head-stale`) when the hotel's newest stamp is over
 *   five minutes old: a property of the hotel's dataset, never of one row. The rows are still served.
 * - The table changes while you walk it: a cursor is a position, not a snapshot. Use `watch()` to
 *   follow changes. Heads change state by expiring without a new stamp, so a delta never shows an
 *   expiry; `watch()->expired()` does.
 * - Page sizes 1–1000 (default 200). Cost 3 per request.
 *
 * @extends PaginatedQuery<PriceRow>
 */
final class PricesQuery extends PaginatedQuery
{
    use PriceModifiers;

    /** At most `n` heads: makes the query bounded, which offers `list()`. */
    public function take(int $n): BoundedPricesQuery
    {
        return new BoundedPricesQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–1000; omitted: the server's default (200)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<PriceRow>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every head, lazily, 1000 per request as you iterate. No request until iteration starts.
     *
     * @return Stream<PriceRow>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first head, or null: exactly one request with `limit=1`. */
    public function first(): ?PriceRow
    {
        return $this->firstItem();
    }

    /**
     * Delta polling from a watermark (null: the first, full walk). Makes no request; the watch's
     * `poll()` walks. It keeps this query's item filters (category, line, type, tradeable, ltd) and
     * refuses `state`, `minPrice`, `maxPrice` and `changedSince` (a head can change in or out of
     * those, which a delta would miss; the watch owns `changed_since`) and any sort but the
     * classname (the walk's order is pinned to it).
     *
     * @param Watermark|string|null $since a delta's `watermark`, or one stored with `toString()`
     */
    public function watch(Watermark|string|null $since = null): PriceWatch
    {
        foreach (['state' => 'state', 'min_price' => 'minPrice', 'max_price' => 'maxPrice', 'changed_since' => 'changedSince'] as $wire => $name) {
            if (isset($this->spec->filters[$wire])) {
                throw new InvalidArgumentException("watch() cannot keep filter({$name}:): a head can change in or out of it between polls. Filter the delta's rows instead.");
            }
        }
        if ($this->spec->sort !== null && $this->spec->sort !== 'classname') {
            throw new InvalidArgumentException("watch() walks by classname; drop sortBy('{$this->spec->sort}').");
        }
        $since = is_string($since) ? Watermark::fromString($since) : $since;

        return new PriceWatch($this->context, $this->spec->withSort('classname')->withFilters(['changed_since' => $since?->asOf]));
    }
}
