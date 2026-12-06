<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * The `type` of an event: `domain.verb_past`, a closed vocabulary per stream. A
 * type this SDK version does not know is `Unrecognized`, with the event's `raw()` kept.
 *
 * Removals (`*Removed`, `*Left`, `*Lost`) never assert a cause: a lost room may have been deleted,
 * traded or hidden; a friend removed may have been removed by either side. See
 * {@see \Furni\Data\Events\Event::isRemoval()}.
 */
enum EventType: string
{
    use WireEnum;

    case UserRenamed = 'user.renamed';
    case UserMottoChanged = 'user.motto_changed';
    case UserLevelUp = 'user.level_up';
    case UserOutfitChanged = 'user.outfit_changed';
    case UserBadgeFirstSeen = 'user.badge_first_seen';
    case UserFriendAdded = 'user.friend_added';
    case UserFriendRemoved = 'user.friend_removed';
    case UserGroupJoined = 'user.group_joined';
    case UserGroupLeft = 'user.group_left';
    case UserGroupAdminGained = 'user.group_admin_gained';
    case UserGroupAdminLost = 'user.group_admin_lost';
    case UserRoomAcquired = 'user.room_acquired';
    case UserRoomLost = 'user.room_lost';
    case UserCameOnline = 'user.came_online';
    case UserWentOffline = 'user.went_offline';
    case GroupMemberJoined = 'group.member_joined';
    case GroupMemberLeft = 'group.member_left';
    case GroupAdminGained = 'group.admin_gained';
    case GroupAdminLost = 'group.admin_lost';
    case RoomRenamed = 'room.renamed';
    case RoomOwnerAcquired = 'room.owner_acquired';
    case RoomOwnerLost = 'room.owner_lost';
    case Unrecognized = '';

    /** A removal: it never asserts why. */
    public function isRemoval(): bool
    {
        return in_array($this, [self::UserFriendRemoved, self::UserGroupLeft, self::UserRoomLost, self::GroupMemberLeft, self::RoomOwnerLost], true);
    }
}
