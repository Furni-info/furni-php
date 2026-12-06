<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use DateTimeInterface;
use Furni\Data\Market\MarketEvent;
use Furni\Enums\MarketEventType;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Query\Events\EventWatch;
use Furni\Query\Stream;
use Furni\Results\Market\Watermark;
use Furni\Results\Page;

/**
 * What both market logs share: the event grammar (types, a time window, the watermark catch-up)
 * over {@see MarketEvent} rows, newest first.
 *
 * @internal
 */
trait MarketEventRows
{
    /** Only these types (calls replace). */
    public function types(MarketEventType ...$types): static
    {
        $allowed = Operations::STREAM_TYPES[$this->spec->operation] ?? [];
        foreach ($types as $type) {
            if (! in_array($type->value, $allowed, true)) {
                throw new \InvalidArgumentException(sprintf('%s never serves %s; it serves %s.', $this->spec->operation, $type->value ?: 'an unrecognized type', implode(', ', $allowed)));
            }
        }

        return $this->withSpec($this->spec->withFilters(['types' => implode(',', array_map(static fn(MarketEventType $t): string => $t->value, $types))]));
    }

    /** Events detected at or after this time (UTC, whole seconds). */
    public function since(DateTimeInterface|string $since): static
    {
        return $this->filtered(['since' => $since]);
    }

    /** Events detected in `[since, until)`; either end may be null. */
    public function between(DateTimeInterface|string|null $since, DateTimeInterface|string|null $until = null): static
    {
        return $this->filtered(['since' => $since, 'until' => $until]);
    }

    /**
     * Catches up with new events from a stored watermark (the newest `detected_at` served
     * minus the 120 s settling window; key events on `id`).
     *
     * @return EventWatch<MarketEvent>
     */
    public function watch(?Watermark $since = null): EventWatch
    {
        return new EventWatch(fn(?Watermark $from): Stream => ($from === null ? $this : $this->since($from->asOf))->stream(), $since);
    }

    /** At most `n` events: offers `list()`. */
    public function take(int $n): BoundedMarketEventsQuery
    {
        return new BoundedMarketEventsQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–200; omitted: the server's default (50)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<MarketEvent>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every event, lazily, 200 per request as you iterate.
     *
     * @return Stream<MarketEvent>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The newest event, or null: exactly one request with `limit=1`. */
    public function first(): ?MarketEvent
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): MarketEvent
    {
        return MarketEvent::fromReader($r);
    }
}
