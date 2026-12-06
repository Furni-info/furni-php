<?php

declare(strict_types=1);

namespace Furni\Data\Hotels;

use Furni\Hydration\Reader;

/** Navigator-summed room occupancy. `allRooms` is null until locked rooms can be counted. */
final readonly class PresenceRooms
{
    public function __construct(public ?int $openFloor, public ?int $allRooms, public ?int $roomCount) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->nullableInt('open_floor'), $r->nullableInt('all_rooms'), $r->nullableInt('room_count'));
    }
}
