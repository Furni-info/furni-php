<?php

declare(strict_types=1);

namespace Furni;

/**
 * What can be attached to a hotel result with `->with(...)`:
 *
 * ```php
 * $hotels = $client->hotels()->with(HotelData::Presence, HotelData::Market)->list();   // one request: ?include=presence,market
 * $hotels->for(Hotel::NL)?->presence->online->confirmed;
 * ```

 * All four are server embeds: one request for all nine hotels, however many are asked for.
 *
 * New cases arrive in minor releases; avoid exhaustive `match` over this enum.
 */
enum HotelData: string
{
    /** The live presence snapshot (`presence`), embedded by the server: no extra requests. */
    case Presence = 'presence';

    /** How many users the collection tracks (`population`). */
    case Population = 'population';

    /** Tracked users seen online in the last 24 h and 7 days (`activity`). */
    case Activity = 'activity';

    /** The hotel's market summary: trades, credit volume, priced items, open offers (`market`). */
    case Market = 'market';
}
