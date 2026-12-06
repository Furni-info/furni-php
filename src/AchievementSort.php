<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `achievements.list`. Ties break on the row's id. */
enum AchievementSort: string
{
    /** by name (the default). */
    case Name = 'name';

    /** by category. */
    case Category = 'category';

    /** oldest first. */
    case CreatedAt = 'created_at';

    /** newest first. */
    case CreatedAtDesc = '-created_at';
}
