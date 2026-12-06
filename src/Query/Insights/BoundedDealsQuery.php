<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\Deal;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * DealsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<Deal>
 */
final class BoundedDealsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<Deal>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<Deal> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?Deal
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Deal
    {
        return Deal::fromReader($r);
    }
}
