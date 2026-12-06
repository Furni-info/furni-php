<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\MarketEntry;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Market\BookSnapshot;
use Furni\Results\Page;

/**
 * `$client->hotel(Hotel::NL)->market()->offers()`: the hotel's open book as of the latest sweep
 * (about every seven minutes), as Habbo presents it: a {@see \Furni\Data\Market\GroupEntry} per
 * ordinary item variant and a {@see \Furni\Data\Market\ListingEntry} per limited-edition copy.
 *
 * ```php
 * $book = $client->hotel(Hotel::NL)->market()->offers();
 * $cheapest = $book->filter(ltd: true)->page(limit: 50);           // LTD listings, cheapest first
 * $copies   = $book->filter(classname: 'wf_ltdproto_act_toggle_state', serial: 399)->take(5)->list();
 * ```
 *
 * - Until the source holds grouped variants, `filter(ltd: false)` answers `not_collected`
 *   (`DataUnavailableException`, reason `GroupedEntriesNotCollected`), and an unfiltered book serves
 *   the listings with `meta()->availability->complete` false and that completeness reason.
 * - `stale` (`sweep-overdue`) after 30 minutes without a sweep; the entries are still served.
 * - Page sizes 1–1000 (default 200). Cost 3 per request.
 *
 * @extends PaginatedQuery<MarketEntry>
 */
final class OffersQuery extends PaginatedQuery
{
    use OfferModifiers;

    /** At most `n` entries: makes the query bounded, which offers `list()`. */
    public function take(int $n): BoundedOffersQuery
    {
        return new BoundedOffersQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–1000; omitted: the server's default (200)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<MarketEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every entry, lazily, 1000 per request as you iterate. Each entry's page is its own position
     * in a live book: an entry can be seen twice or not at all across a sweep rollover.
     *
     * @return Stream<MarketEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first entry, or null: exactly one request with `limit=1`. */
    public function first(): ?MarketEntry
    {
        return $this->firstItem();
    }

    /**
     * Every entry from one sweep: walks every page at the maximum size and, when the sweep moved
     * mid-walk (pages disagree on `meta.freshness.as_of`), walks again, at most `$maxRestarts`
     * times. A restart re-reads every page, so it costs a full walk.
     *
     * @return BookSnapshot<MarketEntry>
     *
     * @throws \Furni\Exceptions\SnapshotUnstableException when every walk spanned a sweep
     */
    public function snapshot(int $maxRestarts = 2): BookSnapshot
    {
        return $this->consistently($maxRestarts);
    }
}
