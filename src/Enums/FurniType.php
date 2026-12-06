<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * What kind of catalogue item a furni is (schema 06 `type`). Accepted as a filter value too.
 */
enum FurniType: string
{
    use WireEnum;

    case Floor = 'floor';
    case Wall = 'wall';
    case Clothing = 'clothing';
    case Effect = 'effect';
    case Badge = 'badge';
    case Pet = 'pet';
    case Other = 'other';

    case Unrecognized = '';
}
