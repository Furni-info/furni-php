<?php

declare(strict_types=1);

namespace Furni\Enums;

/** A movers window: 24 hours (no sales filter: no 24-hour sales fact exists), 7 or 30 closed days. */
enum MoverWindow: string
{
    use WireEnum;

    case Hours24 = '24h';
    case Days7 = '7d';
    case Days30 = '30d';
    case Unrecognized = '';
}
