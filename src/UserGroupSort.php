<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `users.groups`. Ties break on the row's id. */
enum UserGroupSort: string
{
    /** newest first sighting first (the default). */
    case SinceDesc = '-since';

    /** oldest first. */
    case Since = 'since';

    /** by group name. */
    case Name = 'name';

    /** largest group first. */
    case MemberCountDesc = '-member_count';
}
