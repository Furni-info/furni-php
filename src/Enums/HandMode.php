<?php

declare(strict_types=1);

namespace Furni\Enums;

/** How an avatar holds a hand item: `crr=N` carries it, `drk=N` drinks it. A mode added later is `Unrecognized`; the wire string stays in `HandItem::$modes`. */
enum HandMode: string
{
    use WireEnum;

    case Carry = 'crr';
    case Drink = 'drk';

    case Unrecognized = '';
}
