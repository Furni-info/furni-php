<?php

declare(strict_types=1);

namespace Furni;

/** The documented sorts of `users.achievements`. Ties break on the row's id. */
enum UserAchievementSort: string
{
    /** highest score first (the default). */
    case ScoreDesc = '-score';

    /** lowest score first. */
    case Score = 'score';

    /** lowest level first. */
    case Level = 'level';

    /** highest level first. */
    case LevelDesc = '-level';

    /** by name. */
    case Name = 'name';
}
