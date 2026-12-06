<?php

declare(strict_types=1);

namespace Furni\Results\Hotels;

use Furni\Data\Hotels\PresenceOnline;
use Furni\Data\Hotels\PresenceRooms;
use Furni\Data\Hotels\PresenceSnapshot;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Method;
use Furni\Meta\Population;
use Furni\Meta\Timing;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * A hotel's live presence (`$nl->presence()->get()`): the snapshot's fields, with its `meta()`.
 * `meta()->availability` is `stale` (`confirmation-overdue`) when the newest confirmation is more than
 * five minutes old; the values are still served.
 */
final readonly class HotelPresence extends Result
{
    public Hotel $hotel;

    public PresenceOnline $online;

    public PresenceRooms $rooms;

    public Timing $timing;

    public Population $population;

    public Method $method;

    public function __construct(
        /** The same data as the `HotelData::Presence` embed. */
        public PresenceSnapshot $snapshot,
        ResultContext $context,
    ) {
        parent::__construct($context);
        $this->hotel = $snapshot->hotel;
        $this->online = $snapshot->online;
        $this->rooms = $snapshot->rooms;
        $this->timing = $snapshot->timing;
        $this->population = $snapshot->population;
        $this->method = $snapshot->method;
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(PresenceSnapshot::fromReader($r), $context);
    }
}
