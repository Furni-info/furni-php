<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Data\Clothing\PopularEntry;
use Furni\Hydration\Reader;
use Furni\PopularityMetric;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `$client->hotel(…)->clothing()->popular()`: the hotel's items by wearers (or owners), highest
 * first, then classname. Page sizes 1–100 (default 25). Cost 2 per request.
 *
 * @extends PaginatedQuery<PopularEntry>
 */
final class PopularClothingQuery extends PaginatedQuery
{
    /**
     * Narrows and orders the list; calls merge, null means "not set".
     *
     * @param string|null                  $part   one figure part type, e.g. `hr`
     * @param PopularityMetric|string|null $metric what to rank by (the server's default: wearers)
     */
    public function filter(?string $part = null, PopularityMetric|string|null $metric = null): static
    {
        return $this->filtered(['part' => $part, 'metric' => $metric instanceof PopularityMetric ? $metric->value : $metric]);
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedPopularClothingQuery
    {
        return new BoundedPopularClothingQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–100; omitted: the server's default (25)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<PopularEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 100 per request as you iterate.
     *
     * @return Stream<PopularEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?PopularEntry
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): PopularEntry
    {
        return PopularEntry::fromReader($r);
    }
}
