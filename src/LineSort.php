<?php

declare(strict_types=1);

namespace Furni;

/**
 * The documented sorts of one furniline's items (`/furni/lines/{line}`; default `Release`).
 * Unknown release years sort last in both directions.
 */
enum LineSort: string
{
    case Release = 'release';
    case ReleaseDesc = '-release';
    case Classname = 'classname';
    case ClassnameDesc = '-classname';
    case Name = 'name';
    case NameDesc = '-name';
}
