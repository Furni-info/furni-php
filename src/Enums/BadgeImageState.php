<?php

declare(strict_types=1);

namespace Furni\Enums;

/** Whether a badge's art exists: `Missing` codes have no art (`/badges/{code}/image` is a 404). */
enum BadgeImageState: string
{
    use WireEnum;

    case Available = 'available';
    case Missing = 'missing';
    case Unrecognized = '';
}
