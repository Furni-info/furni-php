<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of the clothing catalogue (`/clothing`), both directions. `Name` orders by the
 * displayed name, so it varies with the hotel.
 */
enum ClothingSort: string
{
    case Classname = 'classname';
    case ClassnameDesc = '-classname';
    case Name = 'name';
    case NameDesc = '-name';
    case Release = 'release';
    case ReleaseDesc = '-release';
}
