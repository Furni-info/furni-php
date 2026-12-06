<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * How much data stood behind a deal's reference price (method `deals`): **high** is 10 or more sold
 * days in the 30 with a coefficient of variation (population stddev over the mean of the daily
 * average price) of at most 0.25; **medium** 5 or more with at most 0.50; **low** otherwise.
 */
enum DealConfidence: string
{
    use WireEnum;

    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Unrecognized = '';
}
