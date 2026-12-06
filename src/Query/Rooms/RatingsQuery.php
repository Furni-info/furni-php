<?php

declare(strict_types=1);

namespace Furni\Query\Rooms;

use DateTimeInterface;
use Furni\Data\Rooms\RatingPoint;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * `->rooms()->item($id)->ratings()`: the room's rating at each weekly sample, oldest first. A lost
 * room (its detail answers `NotFoundException`) keeps its history here.
 *
 * Page sizes 1–520 (default 104, two years). Cost 1 per request.
 *
 * @extends PaginatedQuery<RatingPoint>
 */
final class RatingsQuery extends PaginatedQuery
{
    /**
     * The samples taken between two days, both inclusive; either bound may be null (unbounded).
     *
     * @param DateTimeInterface|string|null $from a day (`YYYY-MM-DD`, or a date whose day is taken as is)
     * @param DateTimeInterface|string|null $to   a day, inclusive
     */
    public function between(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to = null): static
    {
        return $this->filtered(['from' => $from, 'to' => $to]);
    }

    /**
     * At most `n` samples: offers `list()`.
     *
     */
    public function take(int $n): BoundedRatingsQuery
    {
        return new BoundedRatingsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–520; omitted: the server's default (104)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<RatingPoint>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every sample, lazily, 520 per request as you iterate.
     *
     * @return Stream<RatingPoint>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The oldest sample in the window, or null: exactly one request with `limit=1`. */
    public function first(): ?RatingPoint
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): RatingPoint
    {
        return RatingPoint::fromReader($r);
    }
}
