<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * Where a loot table is known from: `Furni` (deterministic packs observed on NL) or
 * `ArchiveHabbodex` (a third-party archive; provenance `archived`).
 */
enum LootSource: string
{
    use WireEnum;

    case Furni = 'furni';
    case ArchiveHabbodex = 'archive:habbodex';

    case Unrecognized = '';
}
