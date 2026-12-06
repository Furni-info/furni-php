<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * How an item is obtained (`catalog.acquisition`, a derived estimate; schema 06). `Unknown` is the
 * legitimate wire value `unknown`; `Unrecognized` is a value this SDK version does not know.
 */
enum Acquisition: string
{
    use WireEnum;

    case Shop = 'shop';
    case Campaign = 'campaign';
    case Rare = 'rare';
    case Crafted = 'crafted';
    case Crackable = 'crackable';
    case BundleExclusive = 'bundle_exclusive';
    case Unknown = 'unknown';

    case Unrecognized = '';
}
