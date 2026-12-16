<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use DateTimeInterface;
use Furni\Data\Market\HistoryPoint;
use Furni\Enums\HistoryPeriod;
use Furni\Enums\HistoryResolution;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Market\MarketHistory;
use Furni\Results\Page;

/**
 * `$nl->furni()->item('throne')->market()->history()`: one item's market history on the context's
 * hotel, ascending. It needs a hotel context; without one the terminal throws
 * `HotelContextRequiredException` before any request. Cost 1 per request.
 *
 * ```php
 * $week = $nl->furni()->item('throne')->market()->history()
 *     ->resolution(HistoryResolution::Hourly)->period(HistoryPeriod::Days7)->get();
 * foreach ($week as $hour) {
 *     echo $hour->bucket->format('D H:i'), ' ', $hour->minPrice, '–', $hour->maxPrice, ', ', $hour->openOffers, " open\n";
 * }
 * ```
 *
 * The resolution is `Hourly` unless you choose (this SDK's default; the server's own is `Daily`).
 * `Daily` is Habbo's published statistics per closed day, from the hotel's first served day on
 * (`HistoryPeriod::All` starts there); `Hourly` reaches back 90 days, and an older hourly window
 * is `InvalidParameterException`. Without `period()` or `between()` the window is the last 30 days.
 *
 * Availability, read from `meta()` or the exception's `availability()`:
 * - `NotCollected`: `HourlyNotCollected` (no hourly buckets are held), `HourlyNotObserved` (held,
 *   but the item was seen in no hour of the window), `DailyNotCollected` (no daily
 *   point is served for the hotel yet); these throw on `get()`.
 * - `Stale` (`BucketsNotClosed`): the hotel's newest bucket is late; the points are still served.
 * - `KnownEmpty` (`NoActivityInWindow`), daily only: no sales in the window, a fact about it. An
 *   hourly answer with no points is always `HourlyNotObserved` instead.
 *
 * Freshness: with `Hourly`, `meta()->freshness->asOf` is the end of the item's newest hour in the window, and
 * `nextExpectedAt` is when the hourly feed's next closed hour should land (about three hours and a quarter after
 * it closes): an estimate for the dataset, not the item, so a quiet item is not late for missing it.
 *
 * Page sizes 1–2000 (default 400).
 *
 * @extends PaginatedQuery<HistoryPoint>
 */
final class MarketHistoryQuery extends PaginatedQuery
{
    /** The bucket size; this SDK sends `Hourly` when you do not choose (the server's default is `Daily`). `Unrecognized` is refused (`InvalidArgumentException`). */
    public function resolution(HistoryResolution $resolution): static
    {
        return $this->filtered(['resolution' => $resolution->value]);
    }

    /** The window back from now; replaces `between()`. The server's default is `Days30`. */
    public function period(HistoryPeriod $period): static
    {
        return $this->withSpec($this->spec->withoutFilters(['from', 'to']))->filtered(['period' => $period->value]);
    }

    /**
     * An explicit window of whole days: `from` inclusive, `to` exclusive (a `DateTimeInterface`'s
     * date, or `YYYY-MM-DD`). It overrides `period()`; either end may be null.
     */
    public function between(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to = null): static
    {
        return $this->withSpec($this->spec->withoutFilters(['period', 'from', 'to']))->filtered(['from' => $from, 'to' => $to]);
    }

    /**
     * The whole window: every page at 2000 (usually one request).
     *
     * @throws \Furni\Exceptions\DataUnavailableException when the window is not collected (see above)
     * @throws \Furni\Exceptions\NotFoundException        when the item does not exist
     */
    public function get(): MarketHistory
    {
        return $this->completely(MarketHistory::fromPages(...));
    }

    /** At most `n` points: offers `list()`. */
    public function take(int $n): BoundedMarketHistoryQuery
    {
        return new BoundedMarketHistoryQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–2000; omitted: the server's default (400)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<HistoryPoint>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every point, lazily, 2000 per request as you iterate.
     *
     * @return Stream<HistoryPoint>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The oldest point of the window, or null: one request with `limit=1`. */
    public function first(): ?HistoryPoint
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): HistoryPoint
    {
        return HistoryPoint::fromReader($r);
    }
}
