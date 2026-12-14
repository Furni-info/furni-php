<?php

declare(strict_types=1);

namespace Furni\Query\Search;

use Furni\Data\Badges\BadgeSearchHit;
use Furni\Hydration\Reader;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultList;

/**
 * `badges.search`: `$client->badges()->search('login')->take(10)->list()`. Fuzzy, ranked discovery of
 * badges by any hotel's name or by code; a ranked sample, not an enumeration, so there is no page and
 * no stream (walk the whole set with `$client->badges()->stream()`).
 *
 * On a hotel context (`$client->hotel(Hotel::NL)->badges()->search('login')`) `name` and
 * `description` are that hotel's, and its names win a score tie. The server needs at least two
 * characters. One request, cost 1. No match is an empty list (`emptiness()` is `KnownEmpty`, `no-match`).
 *
 * @since 1.0.0-beta.2
 */
final class BadgeSearchQuery extends Query
{
    use BoundedSearch;

    /**
     * The hits, best first, in the server's ranking (one request). Up to 15 unless `take()` says otherwise.
     *
     * @return ResultList<BadgeSearchHit>
     */
    public function list(): ResultList
    {
        [$hits, $context] = self::items($this->execute(Terminal::List, $this->spec->take), static fn(Reader $r): BadgeSearchHit => BadgeSearchHit::fromReader($r));

        return new ResultList($hits, $context);
    }

    /** The best hit, or null when nothing matched: one request with `limit=1`. */
    public function first(): ?BadgeSearchHit
    {
        return $this->take(1)->list()->first();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }
}
