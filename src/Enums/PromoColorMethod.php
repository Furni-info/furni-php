<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * How a clothing item's presentation colours were derived (schema 07 PromoColor).
 */
enum PromoColorMethod: string
{
    use WireEnum;

    case Mask = 'mask';
    case PaletteSnap = 'palette_snap';
    case Manual = 'manual';

    case Unrecognized = '';
}
