<?php

declare(strict_types=1);

namespace Furni;

/**
 * What can be attached to recipe results with `->with(...)`. New cases arrive in minor releases;
 * avoid exhaustive `match` over this enum.
 */
enum RecipeData: string
{
    /**
     * The full recipe by output (with its alternatives, and a valuation on a hotel context) (`detail`, `/recipes/{output}`), so list pages can show details uniformly. Free on
     * `get()`/`find()`: the root already is it. Localized on a hotel context.
     */
    case Details = 'details';
}
