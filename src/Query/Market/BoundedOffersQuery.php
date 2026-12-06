<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\MarketEntry;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * market.offers bounded by `take(n)`: at most `n` entries, so `list()` is offered.
 *
 * @extends PaginatedQuery<MarketEntry>
 */
final class BoundedOffersQuery extends PaginatedQuery
{
    use OfferModifiers;

    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
     *
     * @return ResultList<MarketEntry>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<MarketEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?MarketEntry
    {
        return $this->firstItem();
    }
}
