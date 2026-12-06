<?php

declare(strict_types=1);

namespace Furni\Query\Meta;

use Furni\Data\Meta\ChangelogEntry;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * The changelog bounded by `take(n)`: at most `n` entries, so `list()` is safe and offered.
 *
 * ```php
 * $client->meta()->changelog()->take(250)->list();   // limit=200, then limit=50; stops at 250
 * ```
 *
 * Each request asks for `min(remaining, 200)`. It stops as soon as it has `n` entries or the
 * server reports no next page; a short or empty page with a next cursor is followed.
 *
 * @extends PaginatedQuery<ChangelogEntry>
 */
final class BoundedChangelogQuery extends PaginatedQuery
{
    use FiltersChangelog;

    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` entries, eagerly, in as few requests as the page cap allows. `meta()` and `response()`
     * are the first page's; `execution()` accounts for every page.
     *
     * @return ResultList<ChangelogEntry>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /**
     * Up to `n` entries, lazily; stops at `n` without requesting a further page.
     *
     * @return Stream<ChangelogEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /**
     * The newest entry, or null when there are none: exactly one request with `limit=1`.
     *
     * @throws \Furni\Exceptions\UnexpectedResponseException when that one page is empty but has a
     *                                                      next cursor (first() never follows it; use
     *                                                      `take(1)->list()` or `stream()` to continue)
     */
    public function first(): ?ChangelogEntry
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): ChangelogEntry
    {
        return ChangelogEntry::fromReader($r);
    }
}
