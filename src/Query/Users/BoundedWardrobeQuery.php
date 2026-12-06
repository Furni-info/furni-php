<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\WardrobeItem;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * WardrobeQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<WardrobeItem>
 */
final class BoundedWardrobeQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<WardrobeItem>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<WardrobeItem> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?WardrobeItem
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): WardrobeItem
    {
        return WardrobeItem::fromReader($r);
    }
}
