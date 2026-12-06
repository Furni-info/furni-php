<?php

declare(strict_types=1);

namespace Furni\Data\Hotels;

use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Method;
use Furni\Meta\Population;
use Furni\Meta\Timing;

final readonly class PresenceSnapshot
{
    public function __construct(
        public Hotel $hotel,
        public PresenceOnline $online,
        public PresenceRooms $rooms,
        public Timing $timing,
        public Population $population,
        public Method $method,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            hotel: $r->enum('hotel', Hotel::class),
            online: PresenceOnline::fromReader($r->object('online')),
            rooms: PresenceRooms::fromReader($r->object('rooms')),
            timing: Timing::fromReader($r->object('timing')),
            population: Population::fromReader($r->object('population')),
            method: Method::fromReader($r->object('method')),
        );
    }
}
