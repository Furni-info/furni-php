<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\HistoryPoint;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * MarketHistoryQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<HistoryPoint>
 */
final class BoundedMarketHistoryQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<HistoryPoint>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<HistoryPoint> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?HistoryPoint
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): HistoryPoint
    {
        return HistoryPoint::fromReader($r);
    }
}
