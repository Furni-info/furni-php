<?php

declare(strict_types=1);

namespace Furni\Query\Events;

use Furni\Data\Events\Event;
use Furni\Hydration\Reader;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\ResultList;

/**
 * An event stream bounded by `take(n)`: at most `n` events, newest first, so `list()` is offered.
 * Filters are set before `take()`.
 *
 * @extends PaginatedQuery<Event>
 */
final class BoundedEventsQuery extends PaginatedQuery
{
    /** Another bound (replaces this one). */
    public function take(int $n): self
    {
        return $this->withSpec($this->bounded($n));
    }

    /**
     * Up to `n` events, eagerly.
     *
     * @return ResultList<Event>
     */
    public function list(): ResultList
    {
        return $this->eagerly();
    }

    /** @return Stream<Event> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?Event
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Event
    {
        return Event::fromReader($r);
    }
}
