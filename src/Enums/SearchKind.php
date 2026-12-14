<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * The kinds of thing a hotel-wide search answers for (`$nl->search($q)->types(SearchKind::Users, …)`).
 *
 * @since 1.0.0-beta.2
 */
enum SearchKind: string
{
    case Users = 'users';
    case Groups = 'groups';
    case Rooms = 'rooms';
    case Furni = 'furni';
    case Badges = 'badges';
}
