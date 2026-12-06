<?php

declare(strict_types=1);

namespace Furni\Query\Search;

use Furni\Data\Rooms\RoomSearchHit;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;

/**
 * `rooms.search`: `$nl->rooms()->search('museum')->filter(category: 'Kunst')->list()`.
 *
 * Covers discovered rooms only, a fraction of the hotel; names as last observed. One request, cost 2. No match is an empty list
 * (`emptiness()` is `KnownEmpty`, `no-match`).
 */
final class RoomSearchQuery extends Query
{
    use BoundedSearch;

    /**
     * Narrows the search; calls merge, null means "not set".
     *
     * @param string|null $category a category exactly as served in RoomSummary::$categories
     */
    public function filter(?string $category = null): static
    {
        return $this->filtered(['category' => $category]);
    }

    /**
     * The hits, best first, in the server's ranking (one request).
     *
     * @return ResultList<RoomSearchHit>
     */
    public function list(): ResultList
    {
        [$hits, $context] = self::items($this->execute(Terminal::List, $this->spec->take), static fn(\Furni\Hydration\Reader $r): RoomSearchHit => RoomSearchHit::fromReader($r));

        return new ResultList($hits, $context);
    }

    /** The best hit, or null when nothing matched: one request with `limit=1`. */
    public function first(): ?RoomSearchHit
    {
        return $this->take(1)->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
