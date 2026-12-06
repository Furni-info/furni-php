<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\LtdLine;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Market\BookSnapshot;
use Furni\Results\Page;

/**
 * `$client->hotel(Hotel::NL)->market()->ltd()`: the hotel's LTD registry, one line per limited
 * edition, built only from serials seen listed on the market (lower bounds, never mint counts).
 *
 * ```php
 * $open = $client->hotel(Hotel::NL)->market()->ltd()->filter(openOnly: true)->sortBy(LtdSort::CheapestOpen)->page(limit: 50);
 * ```
 *
 * Serial sightings start at `meta()->coverage->since`; `highestSerialSeen` and `firstSeenAt` can
 * predate it (an earlier per-hotel record). Page sizes 1–200 (default 50). Cost 2 per request.
 *
 * @extends PaginatedQuery<LtdLine>
 */
final class LtdLinesQuery extends PaginatedQuery
{
    use LtdModifiers;

    /** At most `n` lines: makes the query bounded, which offers `list()`. */
    public function take(int $n): BoundedLtdLinesQuery
    {
        return new BoundedLtdLinesQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<LtdLine>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every line, lazily, 200 per request as you iterate.
     *
     * @return Stream<LtdLine>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first line, or null: exactly one request with `limit=1`. */
    public function first(): ?LtdLine
    {
        return $this->firstItem();
    }

    /**
     * Every line from one sweep: walks every page at the maximum size and, when the sweep moved
     * mid-walk (pages disagree on `meta.freshness.as_of`), walks again, at most `$maxRestarts`
     * times. A restart re-reads every page, so it costs a full walk.
     *
     * @return BookSnapshot<LtdLine>
     *
     * @throws \Furni\Exceptions\SnapshotUnstableException when every walk spanned a sweep
     */
    public function snapshot(int $maxRestarts = 2): BookSnapshot
    {
        return $this->consistently($maxRestarts);
    }
}
