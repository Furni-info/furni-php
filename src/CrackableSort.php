<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of the crackable list (`/crackables`; default `Classname`). There is no sort by
 * observed drops: no openings are observed.
 */
enum CrackableSort: string
{
    case Classname = 'classname';
    case ClassnameDesc = '-classname';
    case UniqueDrops = 'unique_drops';
    case UniqueDropsDesc = '-unique_drops';
}
