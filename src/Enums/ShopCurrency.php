<?php

declare(strict_types=1);

namespace Furni\Enums;

/** The `currency` filter of shop offers: `Credits` is credits with no points; the others match the points type, whatever the credit price. */
enum ShopCurrency: string
{
    use WireEnum;

    case Credits = 'credits';
    case Diamonds = 'diamonds';
    case Duckets = 'duckets';
    case Other = 'other';
    case Unrecognized = '';
}
