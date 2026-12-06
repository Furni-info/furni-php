<?php

declare(strict_types=1);

namespace Furni\Enums;

/** The format of a badge's art. */
enum BadgeImageFormat: string
{
    use WireEnum;

    case Gif = 'gif';
    case Png = 'png';
    case Unrecognized = '';
}
