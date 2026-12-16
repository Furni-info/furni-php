<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * How firmly an item's `earliestKnownAt` is known. Neither value is a release date.
 *
 * @since 1.0.0-beta.4
 */
enum EarliestKnownPrecision: string
{
    use WireEnum;

    /** Furni.info's own first observation of the catalogue entry: `earliestKnownAt` equals `firstSeenAt`. */
    case Observed = 'observed';
    /** An archive saw the item before Furni.info did: the item existed by then, and `earliestKnownAt` can still move earlier. */
    case ArchiveCapture = 'archive_capture';
    case Unrecognized = '';
}
