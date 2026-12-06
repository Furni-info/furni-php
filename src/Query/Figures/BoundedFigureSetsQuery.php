<?php

declare(strict_types=1);

namespace Furni\Query\Figures;

use Furni\Data\Figures\FigureSet;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * FigureSetsQuery bounded by `take(n)`: at most `n` sets, so `list()` is offered. Filters are set
 * before `take()`.
 *
 * @extends PaginatedQuery<FigureSet>
 */
final class BoundedFigureSetsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` sets, eagerly.
     *
     * @return ResultList<FigureSet>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<FigureSet> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?FigureSet
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): FigureSet
    {
        return FigureSet::fromReader($r);
    }
}
