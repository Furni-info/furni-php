<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\TrendingItem;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * TrendingQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<TrendingItem>
 */
final class BoundedTrendingQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<TrendingItem>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<TrendingItem> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?TrendingItem
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): TrendingItem
    {
        return TrendingItem::fromReader($r);
    }
}
