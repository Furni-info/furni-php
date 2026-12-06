<?php

declare(strict_types=1);

namespace Furni\Results\Hotels;

use Furni\Data\Hotels\HotelActivity;
use Furni\Data\Hotels\HotelLane;
use Furni\Data\Hotels\HotelMarket;
use Furni\Data\Hotels\HotelPopulation;
use Furni\Data\Hotels\HotelSummary;
use Furni\Data\Hotels\PresenceSnapshot;
use Furni\Hotel;
use Furni\HotelData;
use Furni\Results\Aggregate;
use Furni\Results\HasRelations;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * One hotel as the hotel list returns it.
 *
 * The card (`hotel`, `name`, `domain`) is read from the root `summary`, which carries everything
 * `/hotels` said about it. Relations requested with `with()` are read without I/O:
 *
 * ```php
 * $hotel->presence->online->confirmed;           // HotelData::Presence (throws when not requested)
 * $hotel->presence ?? null;                      // never throws
 * $hotel->relation(HotelData::Presence)->state;  // Loaded, NotRequested, Unavailable…
 * ```
 *
 * @property-read PresenceSnapshot $presence   `HotelData::Presence`
 * @property-read HotelPopulation  $population `HotelData::Population`
 * @property-read HotelActivity    $activity   `HotelData::Activity`
 * @property-read HotelMarket      $market     `HotelData::Market`
 */
final readonly class HotelEntry extends Aggregate
{
    use HasRelations;

    public Hotel $hotel;

    public string $name;

    public string $domain;

    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public HotelSummary $summary,
        ResultContext $context,
        array $relations = [],
    ) {
        parent::__construct($context);
        $this->relations = self::indexRelations($relations);
        $this->hotel = $summary->hotel;
        $this->name = $summary->name;
        $this->domain = $summary->domain;
    }

    protected static function relationKeys(): array
    {
        return ['presence' => HotelData::Presence, 'population' => HotelData::Population, 'activity' => HotelData::Activity, 'market' => HotelData::Market];
    }

    protected function relationEntity(): string
    {
        return 'hotel '.($this->hotel->value ?: 'unrecognized');
    }

    /** @return list<HotelLane> which datasets are collected on this hotel, and how live they are */
    public function lanes(): array
    {
        return $this->summary->lanes;
    }
}
