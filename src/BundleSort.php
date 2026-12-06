<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of the bundle list (`/bundles`; default `FirstReleaseDesc`, newest first).
 */
enum BundleSort: string
{
    case FirstReleaseDesc = '-first_release';
    case FirstRelease = 'first_release';
    case Name = 'name';
    case NameDesc = '-name';
    case Code = 'code';
    case CodeDesc = '-code';
    case Price = 'price';
    case PriceDesc = '-price';
}
