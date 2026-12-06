<?php

declare(strict_types=1);

namespace Furni\Query\Events;

use DateTimeInterface;
use Furni\Data\Events\Event;
use Furni\Enums\EventSort;
use Furni\Enums\EventType;
use Furni\Feeds\Feed;
use Furni\Feeds\FeedStart;
use Furni\Feeds\Follow;
use Furni\Hotel;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;

/**
 * `$client->hotel(Hotel::NL)->activity()`: the hotel ticker over public profiles, newest first, the
 * last seven days. Cost 1 per request.
 *
 * The feed is a **filtered view**, not an append-only log: a profile turned private leaves it, and
 * one turned public again re-enters with its recent events at their original times, so a page can
 * lose rows or gain rows inside a range already served. That is why there is no `watch()` here:
 * poll the head page instead, and use a user's own streams for anything you keep.
 *
 * @extends PaginatedQuery<Event>
 */
final class ActivityQuery extends PaginatedQuery
{
    use EventRows;

    /** Orders the list by `detected_at`: `EventSort::…`, or the wire form; the default is newest first. */
    public function sortBy(EventSort|string $sort): static
    {
        $wire = $sort instanceof EventSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('activity.feed'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * The ticker as it is written, through the hotel's `activity` feed: a blocking follower
     * for a worker, or `poll()` for one cycle. It carries this query's `types()` as a local filter.
     * Needs the client's feed token. See {@see Follow}.
     *
     * @return Follow<Event>
     */
    public function follow(?FeedStart $start = null): Follow
    {
        $types = is_string($this->spec->filters['types'] ?? null) && $this->spec->filters['types'] !== '' ? explode(',', $this->spec->filters['types']) : [];
        $keyed = $this->withSpec($this->spec->withoutFilters(['since', 'until', 'cursor']));

        return new Follow(
            $this->context->runtime,
            Feed::Activity,
            Hotel::from((string) $this->spec->pathParams['hotel']),
            Event::fromReader(...),
            Operations::STREAM_TYPES['activity.feed'],
            static fn(Event $e): bool => $types === [] || in_array($e->type->value, $types, true),
            static fn(\DateTimeImmutable $from, ?\DateTimeImmutable $until): iterable => $keyed->between($from, $until)->stream(),
            $start ?? FeedStart::latest(),
        );
    }

    /** Only these types (calls replace); a type the feed never serves is refused before any request. */
    public function types(EventType ...$types): static
    {
        $allowed = Operations::STREAM_TYPES['activity.feed'];
        foreach ($types as $type) {
            if (! in_array($type->value, $allowed, true)) {
                throw new \InvalidArgumentException(sprintf('activity.feed never serves %s.', $type->value ?: 'an unrecognized type'));
            }
        }

        return $this->withSpec($this->spec->withFilters(['types' => implode(',', array_map(static fn(EventType $t): string => $t->value, $types))]));
    }

    /** Events detected in this window (UTC, whole seconds); either bound may be null. */
    public function between(DateTimeInterface|string|null $since, DateTimeInterface|string|null $until = null): static
    {
        return $this->filtered(['since' => $since, 'until' => $until]);
    }
}
