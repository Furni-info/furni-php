<?php

declare(strict_types=1);

namespace Furni\Results\Hotels;

use Furni\Hotel;
use Furni\Results\ResultList;

/**
 * The nine hotels, in the API's fixed order.
 *
 * @extends ResultList<HotelEntry>
 */
final readonly class HotelList extends ResultList
{
    /** The entry for one hotel. No I/O. */
    public function for(Hotel $hotel): ?HotelEntry
    {
        foreach ($this as $entry) {
            if ($entry->hotel === $hotel) {
                return $entry;
            }
        }

        return null;
    }
}
