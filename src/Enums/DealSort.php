<?php

declare(strict_types=1);

namespace Furni\Enums;

/** How the deals board is ordered (ties by `furni.id`, so a page boundary is deterministic). */
enum DealSort: string
{
    /** The default: the biggest discount first. */
    case DiscountDesc = '-discount';
    case CurrentPrice = 'current_price';
    case SoldCount30dDesc = '-sold_count_30d';
}
