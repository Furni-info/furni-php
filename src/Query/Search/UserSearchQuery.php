<?php

declare(strict_types=1);

namespace Furni\Query\Search;

use Furni\Data\Users\UserSearchHit;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;

/**
 * `users.search`: `$nl->users()->search('pixel')->filter(formerNames: false)->take(10)->list()`.
 *
 * Covers users held, not every account; private profiles never appear. Ranked by activity tier first (active and recent, then idle, then dormant), then similarity: an idle exact match sorts below every recently active near-miss. One request, cost 2. No match is an empty list
 * (`emptiness()` is `KnownEmpty`, `no-match`).
 */
final class UserSearchQuery extends Query
{
    use BoundedSearch;

    /**
     * Narrows the search; calls merge, null means "not set".
     *
     * @param bool|null $formerNames match held former names too (the server's default: yes)
     */
    public function filter(bool|null $formerNames = null): static
    {
        return $this->filtered(['former_names' => $formerNames]);
    }

    /**
     * The hits, best first, in the server's ranking (one request).
     *
     * @return ResultList<UserSearchHit>
     */
    public function list(): ResultList
    {
        [$hits, $context] = self::items($this->execute(Terminal::List, $this->spec->take), static fn(\Furni\Hydration\Reader $r): UserSearchHit => UserSearchHit::fromReader($r));

        return new ResultList($hits, $context);
    }

    /** The best hit, or null when nothing matched: one request with `limit=1`. */
    public function first(): ?UserSearchHit
    {
        return $this->take(1)->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
