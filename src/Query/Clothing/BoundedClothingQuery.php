<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Clothing\ClothingEntry;
use Furni\Results\ResultList;

/**
 * The clothing.index list bounded by `take(n)`: at most `n` entries, so `list()` is offered. Each
 * request asks for `min(remaining, 500)`; it stops as soon as it has `n` or there is no next page.
 *
 * @extends PaginatedQuery<ClothingEntry>
 */
final class BoundedClothingQuery extends PaginatedQuery
{
    use ClothingModifiers;

    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
     *
     * @return ResultList<ClothingEntry>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<ClothingEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?ClothingEntry
    {
        return $this->firstItem();
    }
}
