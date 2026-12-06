<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\Emptiness;
use Furni\Enums\UserGroup;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\PrivateProfileException;
use Furni\Furni;
use Furni\Hotel;
use Furni\MemberSort;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/**
 * `Furni\Testing\UserFixtures` through the SDK's real query path: every case a profile, group or
 * room page renders, and what the SDK makes of it.
 */
final class UserFixturesTest extends TestCase
{
    private MockTransport $transport;

    private function client(): Client
    {
        $this->transport = UserFixtures::transport();

        return Furni::client('test-key', transport: $this->transport, cache: Cache::memory());
    }

    public function test_profiles_say_why_each_group_is_null(): void
    {
        $users = $this->client()->hotel(Hotel::NL)->users();

        $lurker = $users->item(UserFixtures::UNCOLLECTED)->get();
        self::assertNull($lurker->progression);
        self::assertSame(AvailabilityReason::ProgressionNotCollected, $lurker->groupState(UserGroup::Progression)?->reasonCode);
        $counts = $lurker->groupState(UserGroup::Counts);
        self::assertSame([false, AvailabilityReason::OwnListNotCollected, 3], [$counts?->complete, $counts?->reasonCode, $lurker->counts?->friends], 'partial counts: lower bounds');

        $passerby = $users->item(UserFixtures::UNVISITED)->get();
        self::assertNull($passerby->counts);
        self::assertSame(AvailabilityReason::UserNotVisited, $passerby->groupState(UserGroup::Counts)?->reasonCode);
    }

    public function test_a_private_user_is_a_card_then_403s_and_is_never_cached(): void
    {
        $client = $this->client();
        $user = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PRIVATE);

        self::assertTrue($user->get()->isPrivate());
        self::assertTrue($user->get()->isPrivate());
        self::assertSame(2, $this->transport->sentCount(), 'private, no-store: both reads go to the server');

        $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();
        self::assertSame(3, $this->transport->sentCount(), 'a public profile is cached');

        foreach (['presence', 'outfit', 'wardrobe', 'badges', 'achievements', 'friends', 'groups', 'rooms'] as $subresource) {
            try {
                $query = $user->{$subresource}();
                is_callable([$query, 'page']) ? $query->page() : $query->get();
                self::fail("{$subresource} of a private user");
            } catch (PrivateProfileException $e) {
                self::assertSame(403, $e->status(), $subresource);
            }
        }
    }

    public function test_empty_lists_say_whether_they_are_known_empty(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        self::assertNull($nl->users()->item(UserFixtures::PUBLIC)->friends()->page()->emptiness(), 'not empty');
        self::assertSame(Emptiness::KnownEmpty, $nl->users()->item(UserFixtures::PUBLIC)->friends()->filter(online: true)->page()->emptiness(), 'a complete list the filter empties: no-match');
        $hidden = $nl->users()->item(UserFixtures::RECLUSE)->friends()->page();
        self::assertSame([Emptiness::Indeterminate, AvailabilityState::Indeterminate, AvailabilityReason::HiddenOrEmpty], [$hidden->emptiness(), $hidden->meta()->availability->state, $hidden->meta()->availability->reasonCode]);
        self::assertSame(Emptiness::KnownEmpty, $nl->users()->item(UserFixtures::RECLUSE)->badges()->page()->emptiness());
        self::assertSame(Emptiness::KnownEmpty, $nl->users()->item(UserFixtures::RECLUSE)->rooms()->page()->emptiness());

        $partial = $nl->users()->item(UserFixtures::UNCOLLECTED)->friends()->page();
        self::assertNull($partial->total, 'a partial list has no total');
        self::assertSame(AvailabilityReason::OwnListNotCollected, $partial->meta()->availability->completenessReason);
    }

    public function test_not_collected_lists_throw_with_their_reason(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        foreach ([
            [static fn() => $nl->users()->item(UserFixtures::UNVISITED)->badges()->page(), AvailabilityReason::BadgesNotCollected],
            [static fn() => $nl->users()->item(UserFixtures::UNCOLLECTED)->rooms()->page(), AvailabilityReason::RoomsNotCollected],
            [static fn() => $nl->groups()->item(UserFixtures::UNWALKED_GROUP)->members()->page(), AvailabilityReason::NoCompleteWalk],
        ] as [$call, $reason]) {
            try {
                $call();
                self::fail("{$reason->value} serves no data");
            } catch (DataUnavailableException $e) {
                self::assertSame([AvailabilityState::NotCollected, $reason], [$e->availability()?->state, $e->availability()?->reasonCode]);
            }
        }
    }

    public function test_a_showcase_never_collected_is_null_not_empty(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        $uncollected = $nl->users()->item(UserFixtures::UNCOLLECTED)->get();
        self::assertNull($uncollected->selectedBadges, 'never collected is null, not []');
        self::assertSame(AvailabilityReason::ProgressionNotCollected, $uncollected->meta()->availability->group('selected_badges')?->reasonCode);

        self::assertCount(1, $nl->users()->item(UserFixtures::PUBLIC)->get()->selectedBadges ?? [], 'a collected showcase is a list');
    }

    public function test_badges_first_collected_today_have_no_lower_bound(): void
    {
        $badges = $this->client()->hotel(Hotel::NL)->users()->item(UserFixtures::UNCOLLECTED)->badges()->page();

        self::assertSame([null, null], $badges->map(static fn($b) => $b->timing->earliest));
    }

    public function test_groups_walks_and_the_sort_bound(): void
    {
        $groups = $this->client()->hotel(Hotel::NL)->groups();

        self::assertSame(1834, $groups->item(UserFixtures::GROUP)->members()->page()->total);
        $unwalked = $groups->get(UserFixtures::UNWALKED_GROUP);
        self::assertSame([null, null], [$unwalked->counts, $unwalked->summary->memberCount]);
        self::assertSame(AvailabilityReason::NoCompleteWalk, $unwalked->meta()->availability->group('counts')?->reasonCode);
        $partial = $groups->item(UserFixtures::PARTIAL_GROUP)->members()->page();
        self::assertSame([null, false], [$partial->total, $partial->meta()->availability->complete]);

        try {
            $groups->item(UserFixtures::GROUP)->members()->sortBy(MemberSort::Name)->page();
            self::fail('above the member bound');
        } catch (InvalidParameterException $e) {
            self::assertSame('sort', $e->problem()?->param);
        }
    }

    public function test_rooms_an_undiscovered_group_and_a_lost_room(): void
    {
        $rooms = $this->client()->hotel(Hotel::NL)->rooms();

        $group = $rooms->get(UserFixtures::ROOM_UNDISCOVERED_GROUP)->summary->group;
        self::assertNotNull($group);
        self::assertFalse($group->isDiscovered());
        self::assertNull($rooms->find(UserFixtures::LOST_ROOM), 'no current record');
        self::assertCount(2, $rooms->item(UserFixtures::LOST_ROOM)->ratings()->page(), 'its history is still served');
        self::assertSame(Emptiness::KnownEmpty, $rooms->item(UserFixtures::ROOM)->ratings()->between('2030-01-01')->page()->emptiness());
    }

    public function test_a_live_resolve_says_so_and_costs_more(): void
    {
        $users = $this->client()->hotel(Hotel::NL)->users();

        $held = $users->resolve('Example-Ana');
        $live = $users->resolve('Example-Brightfern');
        self::assertSame([false, 1], [$held->answeredLive(), $held->execution()->cost]);
        self::assertSame([true, 2], [$live->answeredLive(), $live->execution()->cost]);
        self::assertNull($users->find('Nobody'));

        $profile = $users->item($live->habboId())->get();
        self::assertSame(['Example-Brightfern', AvailabilityReason::UserNotVisited], [$profile->name(), $profile->groupState(UserGroup::Counts)?->reasonCode], 'the live-found user, end to end');
    }

    public function test_single_answers_plug_into_a_queue(): void
    {
        $client = Furni::client('test-key', transport: (new MockTransport())->push(UserFixtures::friendsStale()));

        $page = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->friends()->page();
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::ListNotRepulled, 1], [$page->meta()->availability->state, $page->meta()->availability->reasonCode, count($page)]);
    }

    public function test_latency_makes_one_section_slow_without_sleeping(): void
    {
        $clock = new FakeClock();
        $transport = UserFixtures::transport()->withLatency($clock, 2.5, urlContains: '/friends');
        $client = Furni::client('test-key', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock));
        $user = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC);
        $started = $clock->monotonic();

        $results = $client->concurrently(static fn() => $user->get(), static fn() => $user->friends()->page());

        self::assertEqualsWithDelta(2.5, $clock->monotonic() - $started, 0.0001, 'only the friends request was slow');
        self::assertGreaterThanOrEqual(2500.0, $results->execution()->durationMs);
    }

    public function test_search_ranks_by_activity_and_says_what_it_searched(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        $hits = $nl->users()->search('tallow')->list();
        self::assertSame(['Example-Tallowby', 'Example-Mosswick', 'Example-Tallow', 'Example-Tallowspire'], $hits->map(static fn($h): string => $h->user->name), 'an active near-miss above the idle exact match: the server\'s ranking, kept');
        self::assertSame([\Furni\Enums\MatchedOn::FormerName, 'Example-Tallowmoss'], [$hits->toArray()[1]->matchedOn, $hits->toArray()[1]->matchedName]);
        self::assertSame(['tracked_users', 'name_history'], [$hits->meta()->population?->scope, $hits->meta()->coverage?->dataset]);
        self::assertSame(['Example-Tallowby', 'Example-Tallow', 'Example-Tallowspire'], $nl->users()->search('tallow')->filter(formerNames: false)->list()->map(static fn($h): string => $h->user->name));
        self::assertSame('Example-Tallowby', $nl->users()->search('tallow')->first()?->user->name);

        $groups = $nl->groups()->search('guild')->list();
        self::assertSame([1834, null], $groups->map(static fn($h): ?int => $h->group->memberCount));
        self::assertSame(['Example Guild'], $nl->groups()->search('guild')->filter(type: \Furni\Enums\GroupType::Closed)->list()->map(static fn($h): string => $h->group->name));
        self::assertSame(Emptiness::KnownEmpty, $nl->groups()->search('guild')->filter(type: \Furni\Enums\GroupType::Exclusive)->list()->emptiness());

        $rooms = $nl->rooms()->search('museum')->list();
        self::assertSame([412, null], $rooms->map(static fn($h): ?int => $h->room->rating));
        self::assertSame(['Example Showroom'], $nl->rooms()->search('museum')->filter(category: 'Kunst')->list()->map(static fn($h): string => $h->room->name));
        self::assertSame('discovered_rooms', $rooms->meta()->population?->scope);

        foreach ([$nl->users()->search('zzzz'), $nl->groups()->search('zzzz'), $nl->rooms()->search('zzzz')] as $none) {
            self::assertSame(Emptiness::KnownEmpty, $none->list()->emptiness(), 'no match is data');
        }
        try {
            $nl->users()->search('t')->list();
            self::fail('a one-letter q is the server\'s 400');
        } catch (InvalidParameterException $e) {
            self::assertSame('q', $e->param());
        }
    }

}
