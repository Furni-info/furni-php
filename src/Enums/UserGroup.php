<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * The deep field groups of a user profile (schema 02 UserProfile), each null unless collected.
 * `$profile->groupState(UserGroup::Counts)` says why one is null, or that it is partial.
 */
enum UserGroup: string
{
    case Progression = 'progression';
    case SelectedBadges = 'selected_badges';
    case Counts = 'counts';
    case Collected = 'collected';
}
