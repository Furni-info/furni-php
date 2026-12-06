<?php

declare(strict_types=1);

namespace Furni\Query\Groups;

use Furni\Data\Groups\GroupMember;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * MembersQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<GroupMember>
 */
final class BoundedMembersQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<GroupMember>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<GroupMember> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?GroupMember
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): GroupMember
    {
        return GroupMember::fromReader($r);
    }
}
