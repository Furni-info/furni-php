<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\LtdLine;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * market.ltd bounded by `take(n)`: at most `n` lines, so `list()` is offered.
 *
 * @extends PaginatedQuery<LtdLine>
 */
final class BoundedLtdLinesQuery extends PaginatedQuery
{
    use LtdModifiers;

    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` lines, eagerly.
     *
     * @return ResultList<LtdLine>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<LtdLine> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?LtdLine
    {
        return $this->firstItem();
    }
}
