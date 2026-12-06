<?php

declare(strict_types=1);

namespace Furni\Query\Events;

use DateTimeInterface;
use Furni\Data\Events\Event;
use Furni\Enums\EventType;
use Furni\Operations\Operations;
use Furni\Query\PaginatedQuery;
use Furni\Results\Market\Watermark;

/**
 * A multi-type event stream: a user's timeline or friend, group or room events, a group's member
 * events, or a room's owners. Newest first. `types()` narrows it to some of its own types; a type
 * the stream never serves is refused before any request. Cost 1 per request (the timeline 2).
 *
 * ```php
 * $user->timeline()->types(EventType::UserRenamed, EventType::UserLevelUp)->since('2026-09-01T00:00:00Z')->page();
 * $user->groups()->events()->first();
 * ```
 *
 * @extends PaginatedQuery<Event>
 */
final class EventStreamQuery extends PaginatedQuery
{
    use EventRows;

    /** Only these types (calls replace). */
    public function types(EventType ...$types): static
    {
        $allowed = Operations::STREAM_TYPES[$this->spec->operation] ?? [];
        foreach ($types as $type) {
            if (! in_array($type->value, $allowed, true)) {
                throw new \InvalidArgumentException(sprintf('%s never serves %s; it serves %s.', $this->spec->operation, $type->value ?: 'an unrecognized type', implode(', ', $allowed)));
            }
        }

        return $this->withSpec($this->spec->withFilters(['types' => implode(',', array_map(static fn(EventType $t): string => $t->value, $types))]));
    }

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
