<?php

declare(strict_types=1);

namespace Furni;

/**
 * What can be attached to crackable results with `->with(...)`. New cases arrive in minor releases;
 * avoid exhaustive `match` over this enum.
 */
enum CrackableData: string
{
    /**
     * The full container (its loot table, and a valuation on a hotel context) (`detail`, `/crackables/{cn}`), so list pages can show details uniformly. Free on
     * `get()`/`find()`: the root already is it. Localized on a hotel context.
     */
    case Details = 'details';
}
