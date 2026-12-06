<?php

declare(strict_types=1);

namespace Furni\Query\Events;

use Furni\Data\Users\Session;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * SessionsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<Session>
 */
final class BoundedSessionsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<Session>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<Session> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?Session
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Session
    {
        return Session::fromReader($r);
    }
}
