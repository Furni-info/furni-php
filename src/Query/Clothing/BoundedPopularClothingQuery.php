<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Data\Clothing\PopularEntry;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * PopularClothingQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<PopularEntry>
 */
final class BoundedPopularClothingQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<PopularEntry>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<PopularEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?PopularEntry
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): PopularEntry
    {
        return PopularEntry::fromReader($r);
    }
}
