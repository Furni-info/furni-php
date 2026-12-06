<?php

declare(strict_types=1);

namespace Furni\Query\Bundles;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Bundles\BundleEntry;
use Furni\Results\ResultList;

/**
 * The bundles.index list bounded by `take(n)`: at most `n` entries, so `list()` is offered. Each
 * request asks for `min(remaining, 200)`; it stops as soon as it has `n` or there is no next page.
 *
 * @extends PaginatedQuery<BundleEntry>
 */
final class BoundedBundlesQuery extends PaginatedQuery
{
    use BundleModifiers;

    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
     *
     * @return ResultList<BundleEntry>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<BundleEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?BundleEntry
    {
        return $this->firstItem();
    }
}
