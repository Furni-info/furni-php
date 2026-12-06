<?php

declare(strict_types=1);

namespace Furni\Query\Shop;

use Furni\Data\Shop\ShopLimited;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * ShopLimitedQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<ShopLimited>
 */
final class BoundedShopLimitedQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<ShopLimited>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<ShopLimited> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?ShopLimited
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): ShopLimited
    {
        return ShopLimited::fromReader($r);
    }
}
