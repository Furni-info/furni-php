<?php

declare(strict_types=1);

namespace Furni\Enums;

/** The kinds of thing a hotel-wide search answers for (`$nl->search($q)->types(SearchKind::Users, …)`). */
enum SearchKind: string
{
    case Users = 'users';
    case Groups = 'groups';
    case Rooms = 'rooms';
    case Furni = 'furni';
    case Badges = 'badges';
}
