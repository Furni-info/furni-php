<?php

declare(strict_types=1);

namespace Furni\Tests\Support\Synthetic;

/** A synthetic relation vocabulary proving each strategy on the changelog root (tests only). */
enum SyntheticData: string
{
    /** PerEntityRequest: GET /synthetic/{n}/notes (localized: sends the context's hotel). */
    case Notes = 'notes';
    /** CompletePagedRelation: GET /synthetic/{n}/parts, 3 per page, followed to the end. */
    case Parts = 'parts';
    /** Satisfied by the root: the changelog entry itself, no request. */
    case Summary = 'summary';
    /** NotApplicable unless the entry's kind is "added" (decided from the root only). */
    case Badge = 'badge';
}
