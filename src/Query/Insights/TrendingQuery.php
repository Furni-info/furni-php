<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\TrendingItem;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `$client->hotel(…)->market()->trending()`: items whose sales velocity is rising against their own
 * baseline, by `acceleration` descending (`TrendingItem`). Page sizes 1–200 (default 50). Cost 2 per request.
 * Needs published sales on at least 7 of the prior 28 days. `complete: false` (`history-acquisition-unverified`)
 * when a closed day in the 31-day input window is unverified; `known_empty` is `no-trending-items`.
 *
 * @extends PaginatedQuery<TrendingItem>
 */
final class TrendingQuery extends PaginatedQuery
{
    /**
     * Narrows the board; calls merge, null means "not set" (the server's default: 1.0 sales a day).
     *
     * @param float|int|null $minVelocity sales per day over the last 3 closed days
     */
    public function filter(float|int|null $minVelocity = null, ?string $category = null): static
    {
        return $this->filtered(['min_velocity' => $minVelocity, 'category' => $category]);
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedTrendingQuery
    {
        return new BoundedTrendingQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<TrendingItem>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 200 per request as you iterate.
     *
     * @return Stream<TrendingItem>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?TrendingItem
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): TrendingItem
    {
        return TrendingItem::fromReader($r);
    }
}
