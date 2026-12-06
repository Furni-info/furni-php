<?php

declare(strict_types=1);

namespace Furni;

/**
 * The sorts of `$client->badges()`, without a hotel. The count sorts need a hotel: they are on
 * {@see HotelBadgeSort}, for `$client->hotel(…)->badges()`.
 */
enum BadgeSort: string
{
    /** by code (the default). */
    case Code = 'code';

    /** by name. */
    case Name = 'name';
}
