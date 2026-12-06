<?php

declare(strict_types=1);

namespace Furni\Enums;

/** The kind of entity a {@see \Furni\Meta\Ref} points at. */
enum RefKind: string
{
    use WireEnum;

    case Hotel = 'hotel';
    case User = 'user';
    case Group = 'group';
    case Room = 'room';
    case Furni = 'furni';
    case Clothing = 'clothing';
    case Badge = 'badge';
    case Achievement = 'achievement';
    case Bundle = 'bundle';
    case Revision = 'revision';
    case StoredRoom = 'stored_room';

    case Unrecognized = '';
}
