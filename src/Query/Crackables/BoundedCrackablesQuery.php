<?php

declare(strict_types=1);

namespace Furni\Query\Crackables;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Crackables\CrackableEntry;
use Furni\Results\ResultList;

/**
 * The crackables.index list bounded by `take(n)`: at most `n` entries, so `list()` is offered. Each
 * request asks for `min(remaining, 200)`; it stops as soon as it has `n` or there is no next page.
 *
 * @extends PaginatedQuery<CrackableEntry>
 */
final class BoundedCrackablesQuery extends PaginatedQuery
{
    use CrackableModifiers;

    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
     *
     * @return ResultList<CrackableEntry>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<CrackableEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?CrackableEntry
    {
        return $this->firstItem();
    }
}
