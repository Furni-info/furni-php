<?php

declare(strict_types=1);

namespace Furni\Query\Events;

use Furni\Data\Events\Event;
use Furni\Data\Market\MarketEvent;
use Furni\Results\Events\EventDelta;
use Furni\Results\Market\Watermark;

/**
 * Catching up with a stream (`->watch($watermark)->poll()`): each poll walks the stream from
 * the stored watermark, and returns the events oldest first with the next watermark.
 *
 * ```php
 * $delta = $user->timeline()->watch($stored === null ? null : Watermark::fromString($stored))->poll();
 * foreach ($delta as $event) { $seen[$event->id] = $event; }   // upsert by id: the overlap repeats events
 * $stored = $delta->watermark?->toString();
 * ```
 *
 * - The next watermark is the newest `detected_at` served minus the stream's settling window
 *   (120 s), never the client's clock, and never earlier than the one the poll started from. A row can
 *   surface with a stamp up to that window older than rows already served, so the overlap repeats
 *   recent events: **key them on `id`**.
 * - The first poll, without a watermark, walks the whole stream.
 * - Not offered on the activity feed: its pages can gain rows inside a range already served.
 *
 * @template T of Event|MarketEvent
 */
final class EventWatch
{
    /** every stream holds back, and so overlaps by, 120 s. */
    public const SETTLING_SECONDS = 120;

    /**
     * @internal
     *
     * @param \Closure(?Watermark): iterable<T> $events the stream's events from a watermark (all pages, lazily)
     */
    public function __construct(
        private readonly \Closure $events,
        private readonly ?Watermark $since,
    ) {}

    /**
     * One catch-up: every event detected since the watermark (all pages), oldest first.
     *
     * @return EventDelta<T>
     */
    public function poll(): EventDelta
    {
        $byId = [];
        foreach (($this->events)($this->since) as $event) {
            $byId[$event->id] ??= $event;
        }
        $events = array_values($byId);
        usort($events, static fn(Event|MarketEvent $a, Event|MarketEvent $b): int => [$a->timing->detectedAt, $a->id] <=> [$b->timing->detectedAt, $b->id]);

        $next = $this->since;
        if ($events !== []) {
            $newest = Watermark::after($events[count($events) - 1]->timing->detectedAt, self::SETTLING_SECONDS);
            $next = $next === null ? $newest : $next->max($newest);
        }

        return new EventDelta($events, $this->since, $next);
    }
}
