<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Users;

use Furni\Data\Achievements\AchievementSummary;
use Furni\Data\Groups\GroupMember;
use Furni\Data\Rooms\RatingPoint;
use Furni\Data\Rooms\RoomSummary;
use Furni\Data\Users\FriendEntry;
use Furni\Data\Users\GroupMembership;
use Furni\Data\Users\UserAchievement;
use Furni\Data\Users\UserBadge;
use Furni\Data\Users\UserCard;
use Furni\Data\Users\WardrobeItem;
use Furni\Enums\ActivityClass;
use Furni\Enums\BadgeImageFormat;
use Furni\Enums\BadgeImageState;
use Furni\Enums\Gender;
use Furni\Enums\RarityTier;
use Furni\Enums\TimingBasis;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * The row models, hydrated from the schema 02 and 03 examples (tests/Fixtures).
 */
final class UserDataTest extends TestCase
{
    /** @return list<Reader> */
    private static function rows(string $fixture): array
    {
        $out = [];
        foreach (Fixtures::data($fixture) as $i => $row) {
            self::assertIsArray($row);
            $out[] = Reader::of($row, "data[{$i}]");
        }

        return $out;
    }

    public function test_a_card(): void
    {
        $card = UserCard::fromReader(Reader::of(Fixtures::arrayAt(Fixtures::data('hotels.nl.users.resolve@name=Example-Ana'), 'card')));

        self::assertSame(['hhnl-9f1c2a7e', Hotel::NL, 'Example-Ana', Gender::Male, false, true], [$card->habboId, $card->hotel, $card->name, $card->gender, $card->online, $card->profileVisible]);
        self::assertSame('2004-08-14T12:01:33+00:00', $card->memberSince?->format(DATE_ATOM));
        self::assertSame(ActivityClass::Recent, $card->observations->activityClass);
        self::assertSame('2026-09-16T21:40:10+00:00', $card->observations->lastSeenOnlineAt?->format(DATE_ATOM));
    }

    public function test_wardrobe_rows_keep_a_part_the_catalogue_does_not_hold(): void
    {
        [$jacket, , $face] = array_map(WardrobeItem::fromReader(...), self::rows('hotels.nl.users.hhnl-9f1c2a7e.wardrobe'));

        self::assertSame(['clothing_r19_leatherjacket', 'ch', 3942, ['1E1E1E'], true], [$jacket->furni?->id, $jacket->part, $jacket->setId, $jacket->colors, $jacket->wornNow]);
        self::assertNull($face->furni, 'a base part: served with its set, no item');
        self::assertSame([3091, []], [$face->setId, $face->colors]);
    }

    public function test_badges_bound_their_earn_time_from_below_when_they_can(): void
    {
        [$login, $crew] = array_map(UserBadge::fromReader(...), self::rows('hotels.nl.users.hhnl-9f1c2a7e.badges'));

        self::assertSame(['ACH_Login100', 'ACH_Login', 100, RarityTier::Common, true], [$login->code(), $login->achievement?->base, $login->achievement?->level, $login->rarityTier, $login->selected]);
        self::assertSame(TimingBasis::FirstSighting, $login->timing->basis);
        self::assertNull($login->timing->earliest, 'among the first collected: no lower bound');
        self::assertSame([BadgeImageState::Available, BadgeImageFormat::Gif], [$login->badge->image?->state, $login->badge->image?->format]);
        self::assertSame([BadgeImageState::Missing, null], [$crew->badge->image?->state, $crew->badge->image?->format], 'a badge with no art');
        self::assertNull($crew->achievement);
        self::assertSame('2026-09-09T03:58:12+00:00', $crew->timing->earliest?->format(DATE_ATOM));
    }

    public function test_achievement_progress_rows(): void
    {
        $data = Reader::of(Fixtures::data('hotels.nl.users.hhnl-9f1c2a7e.achievements'));
        [$rooms, $login] = $data->listOf('achievements', UserAchievement::fromReader(...));

        self::assertSame(8120, $data->nullableInt('total_score'));
        self::assertSame(['12', 9, 1420, 10, 2000], [$rooms->achievement->id, $rooms->level, $rooms->score, $rooms->maxLevel, $rooms->nextLevelScore]);
        self::assertNull($login->nextLevelScore, 'at the top');
    }

    public function test_friends_and_members_are_user_refs(): void
    {
        [$spritely, $penny] = array_map(FriendEntry::fromReader(...), self::rows('hotels.nl.users.hhnl-9f1c2a7e.friends'));
        [$don] = array_map(GroupMember::fromReader(...), self::rows('hotels.nl.groups.g-hhnl-4f26b1c0.members'));

        self::assertSame(['hhnl-77ab05e3', 'Example-Mosswick', false, 'hoi'], [$spritely->user->id, $spritely->user->name, $spritely->user->online, $spritely->user->motto]);
        self::assertTrue($penny->user->online);
        self::assertSame('2026-08-07T09:12:00+00:00', $spritely->since->format(DATE_ATOM), 'a first sighting, not the date the friendship was made');
        self::assertSame(['Example-Grumbleforth', true], [$don->user->name, $don->isAdmin]);
        self::assertSame('2004-02-11T09:30:00+00:00', $don->memberAccountCreatedAt?->format(DATE_ATOM), 'the account creation date, never a join date');
    }

    public function test_a_membership_carries_its_group(): void
    {
        [$membership] = array_map(GroupMembership::fromReader(...), self::rows('hotels.nl.users.hhnl-9f1c2a7e.groups'));

        self::assertSame(['g-hhnl-4f26b1c0', 'Crime Club', 'closed', 1834, true], [$membership->group->groupId, $membership->group->name, $membership->group->type, $membership->group->memberCount, $membership->isAdmin]);
        self::assertSame(['r-hhnl-88aa3d21', 'CC HQ'], [$membership->group->room?->id, $membership->group->room?->name]);
        self::assertSame('2026-09-14T02:00:00+00:00', $membership->group->observations->memberCountAsOf?->format(DATE_ATOM));
    }

    public function test_a_room_and_an_undiscovered_group(): void
    {
        $row = Fixtures::data('hotels.nl.users.hhnl-9f1c2a7e.rooms')[0];
        self::assertIsArray($row);
        $room = RoomSummary::fromReader(Reader::of($row));

        self::assertSame(['r-hhnl-88aa3d21', 39616466, 'Example Showroom', 412, ['museum'], 25], [$room->roomId, $room->numericId, $room->name, $room->rating, $room->tags, $room->maxVisitors]);
        self::assertNull($room->group, 'no group at all');
        self::assertNull($room->observations->firstSeenAt);

        $row['group'] = ['kind' => 'group', 'id' => 'g-hhnl-77770000', 'hotel' => 'nl', 'name' => null, 'badge_code' => null];
        $bare = RoomSummary::fromReader(Reader::of($row))->group;
        self::assertNotNull($bare);
        self::assertSame('g-hhnl-77770000', $bare->id);
        self::assertFalse($bare->isDiscovered(), 'a bare ref: /groups/{id} answers not-found until a member is seen');
    }

    public function test_rating_points_and_achievements(): void
    {
        [$first, $second] = array_map(RatingPoint::fromReader(...), self::rows('hotels.nl.rooms.r-hhnl-88aa3d21.ratings'));
        [$roomEntry] = array_map(AchievementSummary::fromReader(...), self::rows('hotels.nl.achievements'));

        self::assertSame(['2026-09-07', 405, '2026-09-14', 412], [$first->snapshotDate->format('Y-m-d'), $first->rating, $second->snapshotDate->format('Y-m-d'), $second->rating]);
        self::assertSame(TimingBasis::Snapshot, $first->timing->basis);
        self::assertSame([12, 'explore', 'enabled', 'ACH_RoomEntry'], [$roomEntry->achievementId, $roomEntry->category, $roomEntry->state, $roomEntry->badgeBase]);
        self::assertSame([5000], array_slice(array_map(static fn($l): int => $l->requiredScore, $roomEntry->levels), -1));
    }

    public function test_new_server_values_are_forward_compatible(): void
    {
        $row = Fixtures::data('hotels.nl.users.hhnl-9f1c2a7e.badges')[0];
        self::assertIsArray($row);
        $row['rarity_tier'] = 'celestial';

        self::assertSame(RarityTier::Unrecognized, UserBadge::fromReader(Reader::of($row))->rarityTier);
    }
}
