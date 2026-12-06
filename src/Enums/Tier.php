<?php

declare(strict_types=1);

namespace Furni\Enums;

/** An API key's tier. */
enum Tier: string
{
    use WireEnum;

    case Free = 'free';
    case Donor = 'donor';
    case Partner = 'partner';

    case Unrecognized = '';
}
