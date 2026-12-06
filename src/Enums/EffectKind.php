<?php

declare(strict_types=1);

namespace Furni\Enums;

/** What an effect-map entry is: an avatar effect or a dance (the map's own kinds; a new kind is `Unrecognized`, the wire string stays on `Effect::$type`). */
enum EffectKind: string
{
    use WireEnum;

    case Effect = 'fx';
    case Dance = 'dance';

    case Unrecognized = '';
}
