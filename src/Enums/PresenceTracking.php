<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * How a user's online state is known (schema 02 UserPresence `tracking`).
 *
 * - `Minute`: the user is in the presence set, re-confirmed every few minutes.
 * - `Sweep`: the state is as of the last sweep that saw the user, hours apart.
 */
enum PresenceTracking: string
{
    use WireEnum;

    case Minute = 'minute';
    case Sweep = 'sweep';
    case Unrecognized = '';
}
