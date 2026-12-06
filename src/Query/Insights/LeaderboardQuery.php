<?php

declare(strict_types=1);

namespace Furni\Query\Insights;

use Furni\Data\Insights\LeaderboardEntry;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * One hotel leaderboard, by rank. It ranks a subset (`meta()->population` names it: fully collected
 * public players, discovered rooms or groups, tracked wearers); each entry's `asOf` is its own
 * observation. An empty board is `KnownEmpty` (`board-empty`). Page sizes 1–200 (default 50).
 * Cost 2 per request.
 *
 * @extends PaginatedQuery<LeaderboardEntry>
 */
final class LeaderboardQuery extends PaginatedQuery
{
    /** At most `n` entries: offers `list()`. */
    public function take(int $n): BoundedLeaderboardQuery
    {
        return new BoundedLeaderboardQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<LeaderboardEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every entry, lazily, 200 per request as you iterate.
     *
     * @return Stream<LeaderboardEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The top entry, or null: exactly one request with `limit=1`. */
    public function first(): ?LeaderboardEntry
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): LeaderboardEntry
    {
        return LeaderboardEntry::fromReader($r);
    }
}
