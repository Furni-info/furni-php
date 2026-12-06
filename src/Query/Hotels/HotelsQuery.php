<?php

declare(strict_types=1);

namespace Furni\Query\Hotels;

use Furni\Data\Hotels\HotelSummary;
use Furni\Execution\Relations\HotelRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hotel;
use Furni\HotelData;
use Furni\Query\Enrichable;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Hotels\HotelEntry;
use Furni\Results\Hotels\HotelList;

/**
 * `$client->hotels()`: the nine hotels and which datasets are collected on each. Bounded and
 * hotel-independent.
 *
 * ```php
 * $hotels = $client->hotels()->list();                                    // one request
 * $hotels = $client->hotels()->with(HotelData::Presence)->list();         // still one request: ?include=presence
 * $hotels->for(Hotel::NL)?->presence->online->confirmed;                  // no I/O
 * ```
 */
final class HotelsQuery extends Query
{
    use Enrichable;

    /** The contract lists exactly the nine hotels. */
    private const HOTELS = 9;

    /** Attach data to every hotel. Calls accumulate. `Presence` is embedded by the server: no extra request. */
    public function with(HotelData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }

    /** All nine hotels, in one request (relations included). */
    public function list(): HotelList
    {
        [$summaries, $relations, $context] = $this->executeEnriched(Terminal::List, null, HotelSummary::fromReader(...));
        $entries = [];
        foreach ($summaries as $i => $summary) {
            $entries[] = new HotelEntry($summary, $context, $relations[$i]);
        }

        return new HotelList($entries, $context);
    }

    public function first(): ?HotelEntry
    {
        return $this->list()->first();
    }

    /**
     * One hotel's card (`/hotels/{hotel}`): the same entry as the list's, with the same `with()`.
     * Without `with()`, the card carries the three summary groups (`Population`, `Activity`,
     * `Market`), sent as an explicit `include`; `with()` names exactly the groups embedded.
     * `HotelData::Presence` costs one more unit.
     */
    public function get(Hotel|string $hotel): HotelEntry
    {
        $spec = $this->derivedSpec('hotels.show', 'get()', 'the hotel list', '$client->hotels()', keepRelations: true, pathParams: ['hotel' => Hotel::fromInput($hotel)->value]);
        if ($spec->relations === []) {
            $spec = $spec->withRelations([HotelData::Population, HotelData::Activity, HotelData::Market]);
        }
        [$summary, $relations, $context] = (new self($this->context, $spec))->executeOne(HotelSummary::fromReader(...)) ?? throw new \LogicException('get() never returns null.');

        return new HotelEntry($summary, $context, $relations);
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::List;
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return HotelRelations::registry();
    }

    protected function rootMax(): int
    {
        return self::HOTELS;
    }
}
