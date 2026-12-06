<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\Line;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * The furnilines bounded by `take(n)`.
 *
 * @extends PaginatedQuery<Line>
 */
final class BoundedLinesQuery extends PaginatedQuery
{
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /** @return ResultList<Line> */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<Line> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?Line
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Line
    {
        return Line::fromReader($r);
    }
}
