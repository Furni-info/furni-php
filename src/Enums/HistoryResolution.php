<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * A market history's bucket size (`/furni/{cn}/market/history` `resolution`). `Hourly` covers the
 * last 90 days only: an older window is `InvalidParameterException`.
 */
enum HistoryResolution: string
{
    use WireEnum;

    /** Habbo's published daily statistics, one point per closed day with sales. */
    case Daily = 'daily';

    /** The price range and open-offer stock observed in each hour; no sales figures. */
    case Hourly = 'hourly';

    case Unrecognized = '';
}
