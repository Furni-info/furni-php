<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `shop.limited`. */
enum ShopLimitedSort: string
{
    /** most sold first (the default). */
    case SoldShareDesc = '-sold_share';

    /** fewest remaining first. */
    case Remaining = 'remaining';

    /** newest limited offer first. */
    case FirstSeenDesc = '-first_seen_at';

    /** cheapest in credits first. */
    case Credits = 'credits';
}
