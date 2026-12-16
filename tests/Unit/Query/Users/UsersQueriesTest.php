<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Users;

use Furni\AchievementSort;
use Furni\Enums\ActivityClass;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\PresenceTracking;
use Furni\Enums\PriceState;
use Furni\Enums\RarityTier;
use Furni\Enums\UserGroup;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\PrivateProfileException;
use Furni\FriendSort;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelContext;
use Furni\MemberSort;
use Furni\Testing\MockTransport;
use Furni\UserBadgeSort;
use Furni\WardrobeSort;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The queries through their public entry points, answered by the schema 02 and 03 examples:
 * users.resolve, users.show, users.presence, users.outfit, users.wardrobe, users.badges,
 * users.achievements, users.friends, users.groups, users.rooms, groups.resolve, groups.show,
 * groups.members, rooms.resolve, rooms.show, rooms.ratings, achievements.list, achievements.show.
 */
final class UsersQueriesTest extends TestCase
{
    private const USER = 'hhnl-9f1c2a7e';

    private const PRIVATE = 'hhnl-0b5e7d19';

    private MockTransport $transport;

    private function nl(): HotelContext
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../../Fixtures');

        return Furni::client('k', transport: $this->transport)->hotel(Hotel::NL);
    }

    private function lastUrl(): string
    {
        return (string) $this->transport->lastRequest()?->url;
    }

    public function test_resolve_a_name_then_read_the_profile(): void
    {
        $nl = $this->nl();
        $resolved = $nl->users()->resolve('Example-Ana');

        self::assertStringEndsWith('/v1/hotels/nl/users/resolve?name=Example-Ana', $this->lastUrl());
        self::assertSame([self::USER, 'Example-Ana', false], [$resolved->habboId(), $resolved->card->name, $resolved->card->online]);

        $profile = $nl->users()->item($resolved->habboId())->get();
        self::assertStringEndsWith('/v1/hotels/nl/users/'.self::USER, $this->lastUrl());
        self::assertFalse($profile->isPrivate());
        self::assertSame([41, 212, 497], [$profile->progression?->level, $profile->counts?->friends, $profile->counts?->badges]);
        self::assertSame(['ACH_Login100', 'NL0FC'], array_map(static fn($b): string => $b->id, $profile->selectedBadges ?? []));
        self::assertSame(ActivityClass::Active, $profile->card->observations->activityClass);
        self::assertSame('2026-09-16T04:10:00+00:00', $profile->collected?->badgesAt?->format(DATE_ATOM));
        self::assertSame(AvailabilityState::Available, $profile->groupState(UserGroup::Counts)?->state);
        self::assertNull($profile->groupState(UserGroup::Collected), 'nothing stated for it');
        self::assertFalse($profile->answeredLive());
    }

    public function test_a_private_profile_is_a_card_and_every_subresource_refuses(): void
    {
        $nl = $this->nl();
        $profile = $nl->users()->item(self::PRIVATE)->get();

        self::assertTrue($profile->isPrivate());
        self::assertSame([null, null, null, null], [$profile->progression, $profile->selectedBadges, $profile->counts, $profile->collected]);
        foreach (UserGroup::cases() as $group) {
            self::assertSame(AvailabilityReason::PrivateProfile, $profile->groupState($group)?->reasonCode, $group->value);
        }
        self::assertNull($profile->response()->etag(), 'no validator: nothing may store it');

        $this->expectException(PrivateProfileException::class);
        $nl->users()->item(self::PRIVATE)->badges()->page();
    }

    public function test_find_is_null_only_on_a_404(): void
    {
        $nl = $this->nl();

        self::assertNull($nl->users()->find('Nobody'));
        self::assertNull($nl->users()->item('hhnl-00000000')->find());
        self::assertNull($nl->groups()->find('g-hhnl-00000000'));
        self::assertNull($nl->rooms()->find('r-hhnl-00000000'), 'a lost room: no current record');
        self::assertNull($nl->achievements()->find(99));

        $this->expectException(NotFoundException::class);
        $nl->users()->resolve('Nobody');
    }

    public function test_presence_and_outfit(): void
    {
        $user = $this->nl()->users()->item(self::USER);

        $presence = $user->presence()->get();
        self::assertSame([true, PresenceTracking::Minute], [$presence->online, $presence->tracking]);
        self::assertSame('2026-09-17T09:41:05+00:00', $presence->sessionStartedAt?->format(DATE_ATOM));

        $outfit = $user->outfit()->get();
        self::assertSame(['hr', 'hd', 'ch'], array_map(static fn($p): string => $p->part, $outfit->parts));
        self::assertNull($outfit->parts[1]->furni, 'a base part has no item');
        self::assertSame(PriceState::Priced, $outfit->parts[2]->price?->state);
        self::assertSame([380, 1, 2], [$outfit->valuation?->total, $outfit->valuation?->pricedParts, $outfit->valuation?->unpricedParts]);
        self::assertNull($outfit->valuation?->totalReason, 'a total is a number: no reason');
        self::assertSame('outfit-valuation', $outfit->meta()->method?->name);
    }

    public function test_the_user_lists_send_their_filters_and_sorts(): void
    {
        $nl = $this->nl();
        $user = $nl->users()->item(self::USER);

        self::assertCount(3, $user->wardrobe()->page());
        $user->wardrobe()->filter(part: 'ch', wornNow: true)->sortBy(WardrobeSort::FirstSeen)->page(limit: 500);
        self::assertStringContainsString('/users/'.self::USER.'/wardrobe?limit=500&part=ch&sort=first_seen_at&worn_now=true', $this->lastUrl());

        $badges = $user->badges()->page();
        self::assertSame([2, 497, 'eyJiIjoiTkwwRkMifQ'], [count($badges), $badges->total, $badges->nextCursor]);
        $user->badges()->filter(achievement: false, rarity: RarityTier::Rare)->sortBy(UserBadgeSort::Code)->first();
        self::assertStringContainsString('badges?achievement=false&limit=1&rarity=rare&sort=code', $this->lastUrl());

        $friends = $user->friends()->sortBy(FriendSort::SinceDesc)->take(2)->list();
        self::assertSame(['Example-Mosswick', 'Example-Tallowby'], $friends->map(static fn($f): string => $f->user->name));
        self::assertSame([1834], array_map(static fn($m): ?int => $m->group->memberCount, $user->groups()->page()->toArray()));
        self::assertSame(['Example Showroom'], array_map(static fn($r): string => $r->name, $user->rooms()->page()->toArray()));
    }

    public function test_user_achievements_keep_the_total_score(): void
    {
        $user = $this->nl()->users()->item(self::USER);

        $all = $user->achievements()->get();
        self::assertSame(8120, $all->totalScore);
        self::assertCount(2, $all);
        self::assertSame(['Kamerbezoeker', 'Login'], array_map(static fn($a): ?string => $a->name, $user->achievements()->page()->toArray()), 'a page lists the paged field');
    }

    public function test_groups_rooms_and_achievements(): void
    {
        $nl = $this->nl();

        $group = $nl->groups()->resolve('b0503Xs09114s05013s19114');
        self::assertSame('g-hhnl-4f26b1c0', $group->groupId());
        $detail = $nl->groups()->get($group->groupId());
        self::assertSame([1834, 6, null], [$detail->counts?->members, $detail->counts?->admins, $detail->counts?->onlineMembers]);
        self::assertSame('Example-Grumbleforth', $detail->inferredOwner?->name);
        $members = $nl->groups()->item($group->groupId())->members()->page();
        self::assertSame([1834, true], [$members->total, $members->toArray()[0]->isAdmin]);

        $room = $nl->rooms()->resolve(numericId: 39616466);
        self::assertStringEndsWith('/rooms/resolve?numeric_id=39616466', $this->lastUrl());
        $detail = $nl->rooms()->get($room->roomId());
        self::assertSame([1, 'Example Gallery', 'Example-Ana'], [$detail->renameCount, $detail->previousName, $detail->ownerCard?->name]);
        $ratings = $nl->rooms()->item($room->roomId())->ratings()->between(new \DateTimeImmutable('2026-09-01T23:30:00+02:00'), '2026-09-30')->page();
        self::assertStringContainsString('ratings?from=2026-09-01&to=2026-09-30', $this->lastUrl(), 'the day as given, never shifted to UTC');
        self::assertSame([405, 412], array_map(static fn($p): int => $p->rating, $ratings->toArray()));

        $catalogue = $nl->achievements()->sortBy(AchievementSort::Category)->page();
        self::assertSame([12, 3], array_map(static fn($a): int => $a->achievementId, $catalogue->toArray()));
        $one = $nl->achievements()->get(12);
        self::assertStringEndsWith('/v1/hotels/nl/achievements/12', $this->lastUrl());
        self::assertSame([3, 16120, 3980], [count($one->badges), $one->completion?->usersWithProgress, $one->completion?->perLevel[10]]);
    }

    public function test_every_entry_point_reaches_its_operation(): void
    {
        $nl = $this->nl();
        $user = $nl->users()->item(self::USER);
        $calls = [
            'users.resolve' => static fn() => $nl->users()->resolve('Example-Ana'),
            'users.show' => static fn() => $user->get(),
            'users.presence' => static fn() => $user->presence()->get(),
            'users.outfit' => static fn() => $user->outfit()->get(),
            'users.wardrobe' => static fn() => $user->wardrobe()->page(),
            'users.badges' => static fn() => $user->badges()->page(),
            'users.achievements' => static fn() => $user->achievements()->page(),
            'users.friends' => static fn() => $user->friends()->page(),
            'users.groups' => static fn() => $user->groups()->page(),
            'users.rooms' => static fn() => $user->rooms()->page(),
            'groups.resolve' => static fn() => $nl->groups()->resolve('b0503Xs09114s05013s19114'),
            'groups.show' => static fn() => $nl->groups()->get('g-hhnl-4f26b1c0'),
            'groups.members' => static fn() => $nl->groups()->item('g-hhnl-4f26b1c0')->members()->page(),
            'rooms.resolve' => static fn() => $nl->rooms()->resolve(numericId: 39616466),
            'rooms.show' => static fn() => $nl->rooms()->get('r-hhnl-88aa3d21'),
            'rooms.ratings' => static fn() => $nl->rooms()->item('r-hhnl-88aa3d21')->ratings()->page(),
            'achievements.list' => static fn() => $nl->achievements()->page(),
            'achievements.show' => static fn() => $nl->achievements()->get(12),
        ];
        foreach ($calls as $operation => $call) {
            $call();
            self::assertSame($operation, $this->transport->lastRequest()?->operation, "{$operation} is attributed to its operation");
        }
        self::assertSame(18, $this->transport->sentCount(), 'one request each');
    }

    public function test_undocumented_values_fail_before_any_request(): void
    {
        $members = $this->nl()->groups()->item('g-hhnl-4f26b1c0')->members();

        $this->expectException(InvalidArgumentException::class);
        try {
            $members->sortBy('-name');
        } finally {
            self::assertSame(0, $this->transport->sentCount());
        }
    }

    public function test_the_member_sort_bound_is_the_servers(): void
    {
        $this->nl()->groups()->item('g-hhnl-4f26b1c0')->members()->sortBy(MemberSort::Name)->page();

        self::assertStringContainsString('members?sort=name', $this->lastUrl(), 'sent as asked: the bound is policy, checked by the server (400 param: sort)');
    }
}
