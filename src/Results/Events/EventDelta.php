<?php

declare(strict_types=1);

namespace Furni\Results\Events;

use ArrayIterator;
use Countable;
use Furni\Data\Events\Event;
use Furni\Data\Market\MarketEvent;
use Furni\Results\Market\Watermark;
use IteratorAggregate;
use Traversable;

/**
 * One catch-up of a stream (`EventWatch::poll()`): the events detected since the watermark, oldest
 * first, and where the next catch-up starts. Events in the overlap repeat from one poll to the next:
 * key them on `id`.
 *
 * @template T of Event|MarketEvent
 *
 * @implements IteratorAggregate<int, T>
 */
final readonly class EventDelta implements Countable, IteratorAggregate
{
    /**
     * @param list<T> $events
     */
    public function __construct(
        public array $events,
        /** The watermark this poll started from; null for the first, full walk. */
        public ?Watermark $since,
        /** Where the next poll starts; null only when no event was ever served. */
        public ?Watermark $watermark,
    ) {}

    public function count(): int
    {
        return count($this->events);
    }

    /** @return Traversable<int, T> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->events);
    }
}
