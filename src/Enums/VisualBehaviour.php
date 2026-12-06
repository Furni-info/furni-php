<?php

declare(strict_types=1);

namespace Furni\Enums;

/** How an item behaves when used (`/furni/{cn}/visual`, derived from its declarations). */
enum VisualBehaviour: string
{
    use WireEnum;

    case Static = 'static';
    case Ambient = 'ambient';
    case Toggle = 'toggle';
    case Usage = 'usage';
    case Random = 'random';
    case Crackable = 'crackable';

    case Unrecognized = '';
}
