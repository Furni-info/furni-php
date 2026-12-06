<?php

declare(strict_types=1);

namespace Furni\Query\Presence;

use Furni\Context\QueryContext;
use Furni\Hotel;
use Furni\Query\FetchOne;
use Furni\Query\QuerySpec;
use Furni\Results\Hotels\HotelPresence;

/**
 * `$client->hotel(Hotel::NL)->presence()`: the hotel's online count now, and over time. Getting it
 * makes no request.
 *
 * ```php
 * $now = $nl->presence()->get();          // room floor, confirmed online, the estimate
 * $nl->presence()->history()->between('2026-09-16T00:00:00Z', '2026-09-17T00:00:00Z')->bucket(PresenceBucket::Hour)->page();
 * ```
 */
final class PresenceScope
{
    /** @internal */
    public function __construct(
        private readonly QueryContext $context,
        public readonly Hotel $hotel,
    ) {}

    /**
     * The live snapshot: navigator room floor, confirmed-online users and a capture–recapture
     * estimate. None of them is "the number of players online"; together they bound it. `stale`
     * (`confirmation-overdue`) is still served. Cost 1.
     */
    public function get(): HotelPresence
    {
        return (new FetchOne($this->context, new QuerySpec('hotels.presence', ['hotel' => $this->hotel->value])))->get(HotelPresence::fromReader(...));
    }

    public function history(): PresenceHistoryQuery
    {
        return new PresenceHistoryQuery($this->context, new QuerySpec('presence.history', ['hotel' => $this->hotel->value]));
    }
}
