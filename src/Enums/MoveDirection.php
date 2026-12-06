<?php

declare(strict_types=1);

namespace Furni\Enums;

/** Which way a mover's price went. */
enum MoveDirection: string
{
    use WireEnum;

    case Up = 'up';
    case Down = 'down';
    case Unrecognized = '';
}
