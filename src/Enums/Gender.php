<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * A figure gender as Furni.info writes it: `M`, `F`, and `U` for clothing that fits both.
 *
 * Figure encoding accepts only `Male` and `Female` (the contract's `gender` enum); `Unisex` is a
 * property of clothing, never of a figure. A decoded figure's gender is `null` when the server
 * could not infer one from the parts.
 */
enum Gender: string
{
    use WireEnum;

    case Male = 'M';
    case Female = 'F';
    case Unisex = 'U';

    case Unrecognized = '';
}
