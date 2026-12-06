<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\GroupMembership;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * UserGroupsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<GroupMembership>
 */
final class BoundedUserGroupsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<GroupMembership>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<GroupMembership> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?GroupMembership
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): GroupMembership
    {
        return GroupMembership::fromReader($r);
    }
}
