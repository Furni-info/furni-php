<?php

declare(strict_types=1);

namespace Furni;

/**
 * What can be attached to clothing results with `->with(...)`. New cases arrive in minor releases;
 * avoid exhaustive `match` over this enum.
 */
enum ClothingData: string
{
    /**
     * The full wearable (`detail`, `/clothing/{cn}`), so list pages can show details uniformly. Free on
     * `get()`/`find()`: the root already is it. Localized on a hotel context.
     */
    case Details = 'details';
}
