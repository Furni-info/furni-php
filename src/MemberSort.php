<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `groups.members`. Ties break on the row's id. */
enum MemberSort: string
{
    /** newest membership first (the default). */
    case SinceDesc = '-since';

    /** oldest membership first. */
    case Since = 'since';

    /** by member name; only for groups up to a member bound (policy, 5,000 at launch), above it the server answers 400 with `param: sort`. */
    case Name = 'name';

    /** newest account first; the same bound as `Name`. */
    case AccountCreatedDesc = '-member_account_created_at';
}
