<?php

declare(strict_types=1);

namespace Furni;

/**
 * The state of one relation on one result. "Empty" is not a state: a loaded
 * relation with nothing in it is `Loaded` data.
 */
enum RelationState: string
{
    /** The query did not ask for it (`with(...)` did not include it). */
    case NotRequested = 'not_requested';
    /** The contract says it cannot exist for this entity; no request was made to decide that. */
    case NotApplicable = 'not_applicable';
    /** Fetched (possibly empty, possibly stale: see its `meta()`). */
    case Loaded = 'loaded';
    /** Asked for, but the server served no data for it, or (in `allowPartial()` mode) failed. */
    case Unavailable = 'unavailable';
}
