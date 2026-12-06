<?php

declare(strict_types=1);

namespace Furni\Query\Badges;

use Furni\Data\Badges\BadgeSummary;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * A badge list bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts
 * are set before `take()`.
 *
 * @extends PaginatedQuery<BadgeSummary>
 */
final class BoundedBadgesQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<BadgeSummary>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<BadgeSummary> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?BadgeSummary
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): BadgeSummary
    {
        return BadgeSummary::fromReader($r);
    }
}
