<?php

declare(strict_types=1);

namespace Furni\Render;

/** `?mannequin=`: the base body for item-only renders. The `…Inverted` styles are dark bases for light backgrounds. */
enum Mannequin: string
{
    case Default = 'default';
    case Ghost = 'ghost';
    case Outline = 'outline';
    case DefaultInverted = 'default_inverted';
    case GhostInverted = 'ghost_inverted';
    case OutlineInverted = 'outline_inverted';
}
