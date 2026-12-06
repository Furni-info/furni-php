<?php

declare(strict_types=1);

namespace Furni\Render;

/** The art formats a badge can have (`/badges/{code}/image?format=`): the game's own `gif` or `png`, never converted. */
enum BadgeArtFormat: string
{
    case Gif = 'gif';
    case Png = 'png';
}
