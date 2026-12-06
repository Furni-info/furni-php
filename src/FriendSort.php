<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `users.friends`. Ties break on the row's id. */
enum FriendSort: string
{
    /** by name (the default). */
    case Name = 'name';

    /** newest first sighting first. */
    case SinceDesc = '-since';

    /** oldest first. */
    case Since = 'since';
}
