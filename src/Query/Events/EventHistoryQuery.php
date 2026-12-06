<?php

declare(strict_types=1);

namespace Furni\Query\Events;

use DateTimeInterface;
use Furni\Data\Events\Event;
use Furni\Query\PaginatedQuery;
use Furni\Results\Market\Watermark;

/**
 * A one-type history: a user's names, mottos, levels or outfits, or a room's names. Newest first.
 * There is no `types()`: these streams carry one type each. Cost 1 per request.
 *
 * ```php
 * foreach ($nl->users()->item($id)->names()->page() as $rename) {
 *     echo "{$rename->before?->name} → {$rename->after?->name}, noticed {$rename->timing->detectedAt->format('j M')}\n";
 * }
 * ```
 *
 * @extends PaginatedQuery<Event>
 */
final class EventHistoryQuery extends PaginatedQuery
{
    use EventRows;

    /** Events detected at or after this time (UTC, whole seconds). */
    public function since(DateTimeInterface|string $since): static
    {
        return $this->filtered(['since' => $since]);
    }

    /**
     * Catches up with new events from a stored watermark: see {@see EventWatch}.
     *
     * @return EventWatch<\Furni\Data\Events\Event>
     */
    public function watch(?Watermark $since = null): EventWatch
    {
        return new EventWatch(fn(?Watermark $from): \Furni\Query\Stream => ($from === null ? $this : $this->since($from->asOf))->stream(), $since);
    }
}
