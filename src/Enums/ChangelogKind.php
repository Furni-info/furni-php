<?php

declare(strict_types=1);

namespace Furni\Enums;

/** What a contract changelog entry records (schema 08 `ChangelogEntry.kind`). */
enum ChangelogKind: string
{
    use WireEnum;

    case Added = 'added';
    case Changed = 'changed';
    /** Still served; `sunsetAt` says until when. */
    case Deprecated = 'deprecated';
    case Removed = 'removed';

    case Unrecognized = '';
}
