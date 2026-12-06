<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\MarketEvent;
use Furni\Enums\EventSort;
use Furni\Feeds\Feed;
use Furni\Feeds\FeedStart;
use Furni\Feeds\Follow;
use Furni\Hotel;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;

/**
 * `$client->hotel(…)->market()->events()`: the hotel's market log, newest first: item price and
 * offer-count changes (`scrape_diff`) and listings appearing and vanishing (`sweep_diff`). Rows
 * younger than 120 s are held back; pages younger than three days may still be corrected. Cost 2
 * per request.
 *
 * ```php
 * $nl->market()->events()->types(MarketEventType::PriceDropped)->between($from, $to)->page();
 * $delta = $nl->market()->events()->watch($stored)->poll();
 * ```
 *
 * @extends PaginatedQuery<MarketEvent>
 */
final class MarketEventsQuery extends PaginatedQuery
{
    use MarketEventRows;

    /** Orders the list by `detected_at`: `EventSort::…`, or the wire form; the default is newest first. */
    public function sortBy(EventSort|string $sort): static
    {
        $wire = $sort instanceof EventSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('market.events'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * The log as it is written, through the hotel's `market_events` feed: a blocking
     * follower for a worker, or `poll()` for one cycle. It carries this query's `types()` and
     * `classname` as local filters. Needs the client's feed token. See {@see Follow}.
     *
     * @return Follow<MarketEvent>
     */
    public function follow(?FeedStart $start = null): Follow
    {
        $filters = $this->spec->filters;
        $types = is_string($filters['types'] ?? null) && $filters['types'] !== '' ? explode(',', $filters['types']) : [];
        $classname = is_string($filters['classname'] ?? null) ? $filters['classname'] : null;
        $keyed = $this->withSpec($this->spec->withoutFilters(['since', 'until', 'cursor']));

        return new Follow(
            $this->context->runtime,
            Feed::MarketEvents,
            Hotel::from((string) $this->spec->pathParams['hotel']),
            MarketEvent::fromReader(...),
            Operations::STREAM_TYPES['market.events'],
            static fn(MarketEvent $e): bool => ($types === [] || in_array($e->type->value, $types, true)) && ($classname === null || $e->subject->id === $classname),
            static fn(\DateTimeImmutable $from, ?\DateTimeImmutable $until): iterable => $keyed->between($from, $until)->stream(),
            $start ?? FeedStart::latest(),
        );
    }

    /** One item's events only (the same rows as `->furni()->item($cn)->market()->events()`). */
    public function filter(?string $classname = null): static
    {
        return $this->filtered(['classname' => $classname]);
    }
}
