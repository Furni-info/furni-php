<?php

declare(strict_types=1);

namespace Furni;

/** The sorts of an item's wearer sample. */
enum WearerSort: string
{
    /** the latest sighting first (the default). */
    case ObservedDesc = '-observed_at';

    /** a fixed shuffle per freshness window: the same sample until `meta()->freshness->asOf` moves. */
    case Random = 'random';
}
