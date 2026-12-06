<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * A badge's rarity on one hotel, from its official owner count (OBJECTS BadgeHotelFacet), rarest
 * first. Also a filter on a user's badges (`filter(rarity: RarityTier::Rare)`).
 */
enum RarityTier: string
{
    use WireEnum;

    case Unique = 'unique';
    case Legendary = 'legendary';
    case Mythical = 'mythical';
    case Epic = 'epic';
    case Rare = 'rare';
    case Uncommon = 'uncommon';
    case Common = 'common';
    case Unrecognized = '';
}
