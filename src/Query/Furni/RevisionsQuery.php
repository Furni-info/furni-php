<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\Revision;
use Furni\Data\Furni\RevisionHistory;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->furni()->item('throne')->revisions()`: the item's revision history, newest first.
 * Hotel-independent (no hotel is ever sent).
 *
 * ```php
 * $history = $client->furni()->item('throne')->revisions()->get();      // complete: every page at 200
 * $page    = $client->furni()->item('throne')->revisions()->page(limit: 20);
 * ```
 *
 * The only order is newest first, so there is no `sortBy()`.
 *
 * @extends PaginatedQuery<Revision>
 */
final class RevisionsQuery extends PaginatedQuery
{
    /**
     * The complete history: every page at the maximum size (almost always one request). A
     * continuation that serves no data fails with `DataUnavailableException`; a partial history is
     * never returned as the whole.
     *
     * @throws \Furni\Exceptions\NotFoundException when the item does not exist
     */
    public function get(): RevisionHistory
    {
        return $this->completely(RevisionHistory::fromPages(...));
    }

    /**
     * Exactly one page of revisions.
     *
     * @param int|null $limit 1–200; omitted: the server's default (50)
     *
     * @return Page<Revision>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every revision, lazily, 200 per request.
     *
     * @return Stream<Revision>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The newest revision, or null: one request with `limit=1`. */
    public function first(): ?Revision
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Revision
    {
        return Revision::fromReader($r);
    }
}
