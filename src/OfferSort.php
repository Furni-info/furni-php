<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of a hotel's offer book (`/hotels/{hotel}/market/offers`; default `Price`,
 * cheapest first). Ties break on `(kind, id)`. There is no remaining-lifetime sort: it is not
 * observed in V1.
 */
enum OfferSort: string
{
    case Price = 'price';
    case PriceDesc = '-price';
    case FirstSeen = 'first_seen_at';
    case FirstSeenDesc = '-first_seen_at';
}
