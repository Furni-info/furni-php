<?php

declare(strict_types=1);

namespace Furni\Enums;

/** What a shop offer's product is. Only `Furni` and `Badge` products carry an item reference. */
enum ProductKind: string
{
    use WireEnum;

    case Furni = 'furni';
    case Badge = 'badge';
    case Effect = 'effect';
    case Bot = 'bot';
    case Pet = 'pet';
    case Other = 'other';
    case Unrecognized = '';
}
