<?php

declare(strict_types=1);

namespace Furni\Enums;

/** Where a value comes from. */
enum ProvenanceKind: string
{
    use WireEnum;

    case Fact = 'fact';
    case Observed = 'observed';
    case Derived = 'derived';
    case Archived = 'archived';

    case Unrecognized = '';
}
