<?php

declare(strict_types=1);

namespace Furni\Enums;

/** The points currency of a shop price. `Other` is a points currency the API does not name (a seasonal one; X11). */
enum PointType: string
{
    use WireEnum;

    case Diamonds = 'diamonds';
    case Duckets = 'duckets';
    case Other = 'other';
    case Unrecognized = '';
}
