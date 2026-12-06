<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * What a price head's last stamped observation means (OBJECTS `PriceHead.state`). Switch on it;
 * never infer it from `currentPrice` being null, which is true of three of the four states.
 *
 * - `Priced`: observed within the expiry bound with a lowest open offer (`currentPrice` ≥ 1).
 * - `NoOffers`: observed within the bound, and no listing was open (`openOffers` is 0).
 * - `Unknown`: observed within the bound, but Habbo reported nothing for the item. The stock is
 *   unknown, never zero: do not render it as 0 or as "no offers".
 * - `Expired`: not observed within the bound. The last values are not served as current;
 *   `freshness->asOf` keeps the old stamp. An expiry never appears in a `changed_since` delta.
 */
enum PriceState: string
{
    use WireEnum;

    case Priced = 'priced';
    case NoOffers = 'no_offers';
    case Unknown = 'unknown';
    case Expired = 'expired';
    case Unrecognized = '';
}
