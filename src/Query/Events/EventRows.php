<?php

declare(strict_types=1);

namespace Furni\Query\Events;

use Furni\Data\Events\Event;
use Furni\Hydration\Reader;
use Furni\Query\Stream;
use Furni\Results\Page;

/**
 * The terminals every event stream shares: newest first, on `(timing.detected_at, id)`.
 * The newest 120 s of a stream are never served (its settling window).
 *
 * @internal
 */
trait EventRows
{
    /** At most `n` events: offers `list()`. */
    public function take(int $n): BoundedEventsQuery
    {
        return new BoundedEventsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request), newest first.
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<Event>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every event, lazily, newest first, 200 per request as you iterate.
     *
     * @return Stream<Event>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The newest event, or null: exactly one request with `limit=1`. */
    public function first(): ?Event
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): Event
    {
        return Event::fromReader($r);
    }
}
