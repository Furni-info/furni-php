<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\UserBadge;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * UserBadgesQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<UserBadge>
 */
final class BoundedUserBadgesQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<UserBadge>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<UserBadge> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?UserBadge
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): UserBadge
    {
        return UserBadge::fromReader($r);
    }
}
