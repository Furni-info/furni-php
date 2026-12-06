<?php

declare(strict_types=1);

namespace Furni\Query\Presence;

use Furni\Data\Hotels\PresencePoint;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * PresenceHistoryQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<PresencePoint>
 */
final class BoundedPresenceHistoryQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<PresencePoint>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<PresencePoint> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?PresencePoint
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): PresencePoint
    {
        return PresencePoint::fromReader($r);
    }
}
