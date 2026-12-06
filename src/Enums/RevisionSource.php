<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * Where a revision is known from: `Furni` (observed live) or `Wayback` (an archive capture).
 */
enum RevisionSource: string
{
    use WireEnum;

    case Furni = 'furni';
    case Wayback = 'wayback';

    case Unrecognized = '';
}
