<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of a hotel's bulk prices (`/hotels/{hotel}/market/prices`; default
 * `Classname`). Price sorts place heads without a current price last in both directions; ties
 * break on the classname, in the sort's direction.
 */
enum PriceSort: string
{
    case Classname = 'classname';
    case CurrentPrice = 'current_price';
    case CurrentPriceDesc = '-current_price';
    case AsOf = 'as_of';
    case AsOfDesc = '-as_of';
    /** by the latest look of any outcome (`freshness->verifiedAt`); null while the source does not supply it. */
    case VerifiedAt = 'verified_at';
    case VerifiedAtDesc = '-verified_at';
}
