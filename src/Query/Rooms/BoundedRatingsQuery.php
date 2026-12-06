<?php

declare(strict_types=1);

namespace Furni\Query\Rooms;

use Furni\Data\Rooms\RatingPoint;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * RatingsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<RatingPoint>
 */
final class BoundedRatingsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<RatingPoint>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<RatingPoint> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?RatingPoint
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): RatingPoint
    {
        return RatingPoint::fromReader($r);
    }
}
