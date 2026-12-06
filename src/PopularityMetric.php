<?php

declare(strict_types=1);

namespace Furni;

/** What `clothing()->popular()` ranks by. */
enum PopularityMetric: string
{
    /** players whose last observed figure wears it (the default). */
    case Wearers = 'wearers';

    /** Habbos ever seen owning it. */
    case Owners = 'owners';
}
