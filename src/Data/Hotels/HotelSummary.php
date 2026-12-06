<?php

declare(strict_types=1);

namespace Furni\Data\Hotels;

use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * One hotel as `/hotels` lists it (OBJECTS HotelSummary): its identity and which datasets are
 * collected on it. The `population`, `activity`, `presence` and `market` groups are null unless
 * embedded (`HotelData`), and null when embedded but not collected for this hotel.
 */
final readonly class HotelSummary
{
    /**
     * @param list<HotelLane>         $lanes
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public Hotel $hotel,
        public string $name,
        public string $domain,
        public array $lanes,
        public ?HotelPopulation $population,
        public ?HotelActivity $activity,
        public ?PresenceSnapshot $presence,
        public ?HotelMarket $market,
        private array $raw,
    ) {}

    public static function fromReader(Reader $r): self
    {
        $population = $r->nullableObject('population');
        $activity = $r->nullableObject('activity');
        $presence = $r->nullableObject('presence');
        $market = $r->nullableObject('market');

        return new self(
            hotel: $r->enum('hotel', Hotel::class),
            name: $r->string('name'),
            domain: $r->string('domain'),
            lanes: $r->listOf('lanes', HotelLane::fromReader(...)),
            population: $population === null ? null : HotelPopulation::fromReader($population),
            activity: $activity === null ? null : HotelActivity::fromReader($activity),
            presence: $presence === null ? null : PresenceSnapshot::fromReader($presence),
            market: $market === null ? null : HotelMarket::fromReader($market),
            raw: $r->data(),
        );
    }

    /** The lane for one dataset on this hotel, if it is listed. */
    public function lane(string $dataset): ?HotelLane
    {
        foreach ($this->lanes as $lane) {
            if ($lane->dataset === $dataset) {
                return $lane;
            }
        }

        return null;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
