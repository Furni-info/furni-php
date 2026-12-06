<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\PriceRow;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * market.prices bounded by `take(n)`: at most `n` heads, so `list()` is offered.
 *
 * @extends PaginatedQuery<PriceRow>
 */
final class BoundedPricesQuery extends PaginatedQuery
{
    use PriceModifiers;

    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` heads, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
     *
     * @return ResultList<PriceRow>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<PriceRow> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?PriceRow
    {
        return $this->firstItem();
    }
}
