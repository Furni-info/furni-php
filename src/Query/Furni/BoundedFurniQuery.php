<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\ResultList;

/**
 * The catalogue bounded by `take(n)`: at most `n` entries, so `list()` is safe and offered.
 *
 * ```php
 * $client->hotel(Hotel::NL)->furni()->filter(rare: true)->take(200)->list();   // limit=200, one request
 * $client->furni()->take(700)->list();                                         // limit=500, then limit=200
 * ```
 *
 * Each request asks for `min(remaining, 500)` and it stops as soon as it has `n` entries or the
 * server reports no next page.
 *
 * @extends PaginatedQuery<FurniEntry>
 */
final class BoundedFurniQuery extends PaginatedQuery
{
    use CatalogueModifiers;
    use CatalogueRows;

    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` entries, eagerly, in as few requests as the page cap allows. `meta()` and
     * `response()` are the first page's; `execution()` accounts for every page and relation.
     *
     * @return ResultList<FurniEntry>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /**
     * Up to `n` entries, lazily; stops at `n` without requesting a further page.
     *
     * @return Stream<FurniEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first entry, or null: exactly one request with `limit=1`. */
    public function first(): ?FurniEntry
    {
        return $this->firstItem();
    }
}
