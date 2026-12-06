<?php

declare(strict_types=1);

namespace Furni\Query\Meta;

use Furni\Data\Meta\ChangelogEntry;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * The contract changelog, newest first: `$client->meta()->changelog()`. Keyless and free.
 *
 * An unbounded, cursor-paginated collection, so it offers `page()`, `stream()`, `first()` and
 * `take()` — and no `list()`: bound it first with `take(n)`.
 *
 * ```php
 * $page    = $client->meta()->changelog()->page(limit: 20);                   // one request
 * if ($page->nextCursor !== null) {                                           // null would start over
 *     $more = $client->meta()->changelog()->page(limit: 20, cursor: $page->nextCursor);
 * }
 * $recent  = $client->meta()->changelog()->take(50)->list();                  // at most 50, eager
 * $latest  = $client->meta()->changelog()->first();                           // one request, limit=1
 * foreach ($client->meta()->changelog()->filter(kind: ChangelogKind::Deprecated)->stream() as $entry) {
 *     // every deprecation, fetched 200 at a time as you iterate
 * }
 * ```
 *
 * Page sizes: 1 to 200 (default 50 when `page()` is given no limit).
 *
 * @extends PaginatedQuery<ChangelogEntry>
 */
final class ChangelogQuery extends PaginatedQuery
{
    use FiltersChangelog;

    /** At most `n` entries: makes the query bounded, which offers `list()`. */
    public function take(int $n): BoundedChangelogQuery
    {
        return new BoundedChangelogQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged
     *
     * @return Page<ChangelogEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every entry, lazily, 200 per request as you iterate. No request until iteration starts.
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
