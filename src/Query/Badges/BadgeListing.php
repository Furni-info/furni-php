<?php

declare(strict_types=1);

namespace Furni\Query\Badges;

use DateTimeInterface;
use Furni\Data\Badges\BadgeDetail;
use Furni\Data\Badges\BadgeSummary;
use Furni\Hydration\Reader;
use Furni\Query\FetchOne;
use Furni\Query\QuerySpec;
use Furni\Query\Search\BadgeSearchQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * What both badge builders share: the list's terminals, the watermark and the lookups.
 *
 * @internal
 */
trait BadgeListing
{
    /** Only badges changed at or after this moment (each row's own change stamp); a watermark for incremental sync. */
    public function changedSince(DateTimeInterface|string $since): static
    {
        return $this->filtered(['changed_since' => $since]);
    }

    /**
     * Fuzzy, ranked discovery of badges by any hotel's name or by code (1–25 hits, cost 1): a ranked
     * sample with `list()`, `first()` and `take()`, not a page. On a hotel context names are that hotel's.
     *
     * @since 1.0.0-beta.2
     */
    public function search(string $text): BadgeSearchQuery
    {
        return new BadgeSearchQuery($this->context, $this->derivedSpec('badges.search', 'search()', "the badge list's", '->badges()')->withFilters(['q' => $text]));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedBadgesQuery
    {
        return new BoundedBadgesQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request; cost 2), with `total`.
     *
     * @param int|null    $limit  1–500; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<BadgeSummary>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every badge, lazily, 500 per request as you iterate.
     *
     * @return Stream<BadgeSummary>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?BadgeSummary
    {
        return $this->firstItem();
    }

    /**
     * One badge by code (cost 1).
     *
     * @throws \Furni\Exceptions\NotFoundException when the code is unknown
     */
    public function get(string $code): BadgeDetail
    {
        return $this->lookup($code)->get(BadgeDetail::fromReader(...));
    }

    /** Like `get()`, but null when the code is unknown (404). */
    public function find(string $code): ?BadgeDetail
    {
        return $this->lookup($code)->find(BadgeDetail::fromReader(...));
    }

    protected function row(Reader $r): BadgeSummary
    {
        return BadgeSummary::fromReader($r);
    }

    private function lookup(string $code): FetchOne
    {
        return new FetchOne($this->context, new QuerySpec('badges.show', ['code' => $code]));
    }
}
