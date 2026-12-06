<?php

declare(strict_types=1);

namespace Furni\Query\Search;

use Furni\Data\Groups\GroupSearchHit;
use Furni\Enums\GroupType;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;

/**
 * `groups.search`: `$nl->groups()->search('guild')->filter(type: GroupType::Closed)->first()`.
 *
 * Covers discovered groups only (a tracked member was seen in them), ranked by similarity and size; the size is the last complete walk's. One request, cost 2. No match is an empty list
 * (`emptiness()` is `KnownEmpty`, `no-match`).
 */
final class GroupSearchQuery extends Query
{
    use BoundedSearch;

    /**
     * Narrows the search; calls merge, null means "not set".
     *
     * @param GroupType|string|null $type one group type
     */
    public function filter(GroupType|string|null $type = null): static
    {
        return $this->filtered(['type' => $type instanceof GroupType ? $type->value : $type]);
    }

    /**
     * The hits, best first, in the server's ranking (one request).
     *
     * @return ResultList<GroupSearchHit>
     */
    public function list(): ResultList
    {
        [$hits, $context] = self::items($this->execute(Terminal::List, $this->spec->take), static fn(\Furni\Hydration\Reader $r): GroupSearchHit => GroupSearchHit::fromReader($r));

        return new ResultList($hits, $context);
    }

    /** The best hit, or null when nothing matched: one request with `limit=1`. */
    public function first(): ?GroupSearchHit
    {
        return $this->take(1)->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
