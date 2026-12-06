<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\Mover;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * MoversQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<Mover>
 */
final class BoundedMoversQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<Mover>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<Mover> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?Mover
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Mover
    {
        return Mover::fromReader($r);
    }
}
