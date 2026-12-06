<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * How a revision changed from the previous one (schema 06 RevisionTransition, derived).
 */
enum TransitionKind: string
{
    use WireEnum;

    case Redrawn = 'redrawn';
    case Recropped = 'recropped';
    case SpritesChanged = 'sprites_changed';
    case MetadataOnly = 'metadata_only';

    case Unrecognized = '';

    /** A short English label for display, e.g. "Redrawn". */
    public function label(): string
    {
        return match ($this) {
            self::Redrawn => 'Redrawn',
            self::Recropped => 'Recropped',
            self::SpritesChanged => 'Sprites changed',
            self::MetadataOnly => 'Metadata only',
            self::Unrecognized => 'Changed',
        };
    }
}
