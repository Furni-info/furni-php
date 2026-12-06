<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * The kind of an offer-book entry (OBJECTS `MarketEntry.kind`), as Habbo presents the offer.
 *
 * - `Group`: an ordinary item variant: its cheapest listing and how many listings stand behind it.
 * - `Listing`: one limited-edition copy, with its serial.
 *
 * The kind is a property of the offer (a serial on it), never of the item's catalogue flags.
 */
enum EntryKind: string
{
    use WireEnum;

    case Group = 'group';
    case Listing = 'listing';
    case Unrecognized = '';
}
