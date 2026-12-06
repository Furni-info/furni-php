<?php

declare(strict_types=1);

namespace Furni\Query\Presence;

use DateTimeInterface;
use Furni\Data\Hotels\PresencePoint;
use Furni\Enums\PresenceBucket;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `$client->hotel(Hotel::NL)->presence()->history()`: the hotel's presence series, ascending, one
 * point per bucket, dense (an empty bucket is served with `samples` 0). Without `between()` the
 * server serves the last 7 days by its own clock. Cost 2 per request.
 *
 * The server decides the range rules: `Minute` buckets only for ranges up to 2 days,
 * `FiveMinutes` up to 31 days, and at most 400 days in all; anything else is
 * `InvalidParameterException` (`param` names it). A range wholly before the series start is
 * `known_empty` (`range-before-series`); `emptiness()` says `KnownEmpty`.
 *
 * Page sizes 1–1000 (default 500).
 *
 * @extends PaginatedQuery<PresencePoint>
 */
final class PresenceHistoryQuery extends PaginatedQuery
{
    /**
     * The range: `from` inclusive, `to` exclusive (UTC; a string must be RFC 3339 with `Z`). Either
     * may be null: the server's default (7 days ago, now).
     */
    public function between(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to = null): static
    {
        return $this->filtered(['from' => $from, 'to' => $to]);
    }

    /** The bucket width; the server's default is `FiveMinutes`. */
    public function bucket(PresenceBucket $bucket): static
    {
        return $this->filtered(['bucket' => (string) $bucket->value]);
    }

    /** At most `n` points: offers `list()`. */
    public function take(int $n): BoundedPresenceHistoryQuery
    {
        return new BoundedPresenceHistoryQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–1000; omitted: the server's default (500)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<PresencePoint>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every point, lazily, 1000 per request as you iterate.
     *
     * @return Stream<PresencePoint>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?PresencePoint
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): PresencePoint
    {
        return PresencePoint::fromReader($r);
    }
}
