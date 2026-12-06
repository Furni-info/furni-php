<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Client;
use Furni\Data\Events\Event;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\Emptiness;
use Furni\Enums\EventType;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\PrivateProfileException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\EventFixtures;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/**
 * `Furni\Testing\EventFixtures` through the SDK's real query path: the histories a profile, group
 * and room page renders.
 */
final class EventFixturesTest extends TestCase
{
    private function client(): Client
    {
        return Furni::client('test-key', transport: EventFixtures::transport());
    }

    public function test_the_timeline_every_type_two_pages_and_the_tricky_rows(): void
    {
        $user = $this->client()->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC);

        $events = iterator_to_array($user->timeline()->stream(), false);
        self::assertCount(16, $events, 'two pages, the cursor followed');
        $types = array_unique(array_map(static fn(Event $e): string => $e->type->value, $events));
        sort($types);
        self::assertCount(13, $types, 'every user type');

        $batch = array_values(array_filter($events, static fn(Event $e): bool => $e->type === EventType::UserBadgeFirstSeen && $e->timing->earliest === null));
        self::assertCount(3, $batch, 'a first-collection batch: no lower bound');
        self::assertCount(1, array_unique(array_map(static fn(Event $e): string => $e->timing->detectedAt->format(DATE_ATOM), $batch)));

        $byType = [];
        foreach ($events as $event) {
            $byType[$event->type->value] ??= $event;
        }
        $of = static fn(string $type): Event => $byType[$type] ?? self::fail("no {$type}");
        self::assertNull($of('user.friend_removed')->before?->since);
        self::assertNull($of('user.group_joined')->after?->isAdmin);
        self::assertSame([40, 43], [$of('user.level_up')->before?->level, $of('user.level_up')->after?->level], 'levels can skip');
        self::assertSame('2019-03-02T17:44:10+00:00', $of('user.room_acquired')->timing->occurredAt?->format(DATE_ATOM));
        self::assertTrue($of('user.room_lost')->isRemoval());

        self::assertCount(1, $user->timeline()->types(EventType::UserRenamed)->page());
        self::assertSame(Emptiness::KnownEmpty, $user->timeline()->types(EventType::UserRoomLost)->page()->emptiness());
    }

    public function test_not_collected_partial_and_private(): void
    {
        $users = $this->client()->hotel(Hotel::NL)->users();

        foreach ([
            [static fn() => $users->item(UserFixtures::UNVISITED)->timeline()->page(), AvailabilityReason::UserNotVisited],
            [static fn() => $users->item(UserFixtures::RECLUSE)->friends()->events()->page(), AvailabilityReason::NoBaselinePull],
            [static fn() => $users->item(UserFixtures::RECLUSE)->groups()->events()->page(), AvailabilityReason::NoBaselinePull],
            [static fn() => $users->item(UserFixtures::UNCOLLECTED)->rooms()->events()->page(), AvailabilityReason::RoomsNotCollected],
            [static fn() => $users->item(UserFixtures::UNCOLLECTED)->levels()->page(), AvailabilityReason::ProgressionNotCollected],
            [static fn() => $users->item(UserFixtures::RECLUSE)->sessions()->page(), AvailabilityReason::PresenceNotTracked],
        ] as [$call, $reason]) {
            try {
                $call();
                self::fail("{$reason->value}: no data");
            } catch (DataUnavailableException $e) {
                self::assertSame($reason, $e->availability()?->reasonCode);
            }
        }

        $partial = $users->item(UserFixtures::UNCOLLECTED)->friends()->events()->page();
        self::assertSame([false, AvailabilityReason::OwnListNotCollected], [$partial->meta()->availability->complete, $partial->meta()->availability->completenessReason]);

        $this->expectException(PrivateProfileException::class);
        $users->item(UserFixtures::PRIVATE)->timeline()->page();
    }

    public function test_sessions_groups_rooms_and_the_lost_room(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        $sessions = $nl->users()->item(UserFixtures::PUBLIC)->sessions()->page();
        self::assertSame([true, false], $sessions->map(static fn($s): bool => $s->isOpen()));
        self::assertSame(Emptiness::KnownEmpty, $nl->users()->item(UserFixtures::PUBLIC)->sessions()->between('2030-01-01T00:00:00Z')->page()->emptiness());

        self::assertSame(['group.admin_lost', 'group.member_left', 'group.admin_gained', 'group.member_joined'], $nl->groups()->item(UserFixtures::GROUP)->members()->events()->page()->map(static fn(Event $e): string => $e->type->value));

        self::assertNull($nl->rooms()->find(UserFixtures::LOST_ROOM), 'no current record');
        $owners = $nl->rooms()->item(UserFixtures::LOST_ROOM)->owners()->page();
        self::assertSame([EventType::RoomOwnerLost, EventType::RoomOwnerAcquired], $owners->map(static fn(Event $e): EventType => $e->type), 'its history is still served');
        self::assertCount(1, $nl->rooms()->item(UserFixtures::LOST_ROOM)->names()->page());
    }

    public function test_the_activity_feed(): void
    {
        $client = $this->client();

        $feed = $client->hotel(Hotel::NL)->activity()->page();
        self::assertCount(16, $feed);
        $renamed = $feed->toArray()[2];
        self::assertSame([EventType::RoomRenamed, 'user', 'room'], [$renamed->type, $renamed->subject->kind->value, $renamed->object?->kind->value], 'framed on the owner');
        self::assertSame(Emptiness::KnownEmpty, $client->hotel(Hotel::NL)->activity()->between('2030-01-01T00:00:00Z')->page()->emptiness());
        $stale = $client->hotel(Hotel::DE)->activity()->page();
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::ActivityFeedLagging, 1], [$stale->meta()->availability->state, $stale->meta()->availability->reasonCode, count($stale)]);
    }

    public function test_an_unknown_type_is_kept(): void
    {
        $client = Furni::client('test-key', transport: (new MockTransport())->push(EventFixtures::timelineWithUnrecognizedType()));

        $event = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->timeline()->first();
        self::assertSame([EventType::Unrecognized, 'user.hat_tipped', 'Example-Ana'], [$event?->type, $event?->raw()['type'] ?? null, $event?->subject->name]);
    }

    public function test_profile_routes_still_answer(): void
    {
        self::assertSame('Example-Ana', $this->client()->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get()->name(), 'UserFixtures behind EventFixtures');
    }
}
