<?php

declare(strict_types=1);

namespace Furni\Enums;

/** How widely an item is owned on a hotel, as the server labels its share of the tracked population. */
enum PopularityLabel: string
{
    use WireEnum;

    case VeryNiche = 'very_niche';
    case Niche = 'niche';
    case Common = 'common';
    case Popular = 'popular';
    case WildlyPopular = 'wildly_popular';
    case Unrecognized = '';
}
