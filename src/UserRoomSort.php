<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `users.rooms`. Ties break on the row's id. */
enum UserRoomSort: string
{
    /** highest rating first (the default). */
    case RatingDesc = '-rating';

    /** lowest rating first. */
    case Rating = 'rating';

    /** oldest room first. */
    case CreatedAt = 'created_at';

    /** newest room first. */
    case CreatedAtDesc = '-created_at';

    /** by name. */
    case Name = 'name';
}
