<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\FriendEntry;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * FriendsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<FriendEntry>
 */
final class BoundedFriendsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<FriendEntry>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<FriendEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?FriendEntry
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): FriendEntry
    {
        return FriendEntry::fromReader($r);
    }
}
