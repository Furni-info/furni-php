<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Rooms\RoomSummary;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * UserRoomsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<RoomSummary>
 */
final class BoundedUserRoomsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<RoomSummary>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<RoomSummary> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?RoomSummary
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): RoomSummary
    {
        return RoomSummary::fromReader($r);
    }
}
