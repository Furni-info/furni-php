<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of an LTD's serial sightings (`/furni/{cn}/market/serials`; default
 * `Serial`). Ties break on `(first_seen_at, offer_id)`.
 */
enum SerialSort: string
{
    case Serial = 'serial';
    case FirstSeenDesc = '-first_seen_at';
    case LastSeenDesc = '-last_seen_at';
    case Price = 'price';
}
