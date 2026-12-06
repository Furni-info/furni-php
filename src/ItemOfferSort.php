<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of one item's book (`/furni/{cn}/market/offers`; default `Price`). `Serial`
 * is only valid when the item's entries are listings (a limited edition): on an ordinary item the
 * server answers `InvalidParameterException`.
 */
enum ItemOfferSort: string
{
    case Price = 'price';
    case PriceDesc = '-price';
    case FirstSeen = 'first_seen_at';
    case FirstSeenDesc = '-first_seen_at';
    case Serial = 'serial';
}
