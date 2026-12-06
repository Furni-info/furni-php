<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * The market log's event types (schema 04). The six item-level ones come from comparing price-head
 * observations (`scrape_diff`, bounded by the item's cadence); `OfferListed`/`OfferVanished` from
 * consecutive offer-book sweeps (`sweep_diff`). A vanished offer was sold, expired or withdrawn.
 */
enum MarketEventType: string
{
    use WireEnum;

    case Listed = 'market.listed';
    case Delisted = 'market.delisted';
    case PriceDropped = 'market.price_dropped';
    case PriceRose = 'market.price_rose';
    case Appeared = 'market.appeared';
    case Disappeared = 'market.disappeared';
    case OfferListed = 'market.offer_listed';
    case OfferVanished = 'market.offer_vanished';
    case Unrecognized = '';
}
