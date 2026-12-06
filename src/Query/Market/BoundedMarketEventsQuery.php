<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\MarketEvent;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * A market log bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set
 * before `take()`.
 *
 * @extends PaginatedQuery<MarketEvent>
 */
final class BoundedMarketEventsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` rows, eagerly.
     *
     * @return ResultList<MarketEvent>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<MarketEvent> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?MarketEvent
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): MarketEvent
    {
        return MarketEvent::fromReader($r);
    }
}
