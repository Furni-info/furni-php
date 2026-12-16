<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * Why an outfit's valuation `total` is null. Both are facts about this figure on this hotel at `as_of`, not errors.
 *
 * @since 1.0.0-beta.3
 */
enum OutfitTotalReason: string
{
    use WireEnum;

    /** No part of the figure is valued as a tradeable item (starter clothes, base body parts, untradeable sets): nothing to sell. */
    case NoTradeableParts = 'no-tradeable-parts';
    /** At least one part is a tradeable item but none has a current price: the value exists and is unknown. */
    case NoCurrentPrices = 'no-current-prices';
    case Unrecognized = '';
}
