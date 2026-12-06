<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Contract-valid answers for tests: every event stream, sessions and the activity feed, as real
 * responses for {@see MockTransport}. The SDK's contract suite validates every one, except the
 * deliberate unknown-type case ({@see timelineWithUnrecognizedType()}).
 *
 * Users, groups and rooms are {@see UserFixtures}'s, and `transport()` answers everything
 * UserFixtures does as well, so a profile page and its histories run from one transport:
 *
 * ```php
 * $client = Furni::client('test-key', transport: EventFixtures::transport());
 * $user = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC);
 * $user->timeline()->page();                     // every user type; a next page via the cursor
 * $user->timeline()->types(EventType::UserRenamed)->page();
 * ```
 *
 * Cases: the timeline with every user type (a level-up that skips levels, a first-collection badge
 * batch with `earliest` null, a friend removal with `since` null, a group join with `isAdmin` null, a
 * room acquired with Habbo's creation time), `types=` narrowing and emptying it, a second page;
 * `user-not-visited` ({@see UserFixtures::UNVISITED}); friend and group events `no-baseline-pull`
 * ({@see UserFixtures::RECLUSE}); friend events partial and room events `rooms-not-collected` and
 * levels `progression-not-collected` ({@see UserFixtures::UNCOLLECTED}); 403 on every stream of
 * {@see UserFixtures::PRIVATE}; sessions closed and open, `presence-not-tracked` (RECLUSE) and
 * `no-sessions-in-range` (a `from` in 2030); the group's member events; the room's names and owners;
 * the lost room's names and owners (with `room.owner_lost`) while its detail is 404; the activity feed
 * with all sixteen types, `no-events-in-window` (a `since` in 2030) and stale (DE).
 */
final class EventFixtures
{
    private const WARM = 'public, max-age=300, s-maxage=300, stale-while-revalidate=600';

    private const BATCH = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=3600';

    private const NEXT = 'eyJ0IjoicGFnZTIifQ';

    private function __construct() {}

    // --- the timeline --------------------------------------------------------------------------

    /** PUBLIC's timeline, first page (with a next cursor): every user type, newest first. */
    public static function timeline(): Response
    {
        return self::stream([
            self::event('01JS4T00000000000000000016', 'user.room_lost', self::user(), self::room(), ['created_at' => '2019-03-02T17:44:10Z'], null, self::timing('2026-09-17T06:00:00Z', 'missed_twice', '2026-09-10T06:00:00Z')),
            self::event('01JS4T00000000000000000015', 'user.group_admin_lost', self::user(), self::group(), ['is_admin' => true], ['is_admin' => false], self::timing('2026-09-16T11:00:00Z', 'confirmed', '2026-09-15T11:00:00Z')),
            self::event('01JS4T00000000000000000014', 'user.group_left', self::user(), self::ref('group', 'g-hhnl-5a6b7c8d', 'Tinkers Corner'), ['is_admin' => null], null, self::timing('2026-09-15T11:00:00Z', 'missed_twice', null)),
            self::event('01JS4T00000000000000000013', 'user.friend_removed', self::user(), self::ref('user', 'hhnl-12340000', 'Example-Copperwind'), ['since' => null], null, self::timing('2026-09-14T03:20:10Z', 'missed_twice', null)),
            self::event('01JS4T00000000000000000012', 'user.level_up', self::user(), null, ['level' => 40, 'experience' => 121000], ['level' => 43, 'experience' => 139900], self::timing('2026-09-13T04:00:00Z', 'confirmed', '2026-09-05T04:00:00Z')),
            self::event('01JS4T00000000000000000011', 'user.badge_first_seen', self::user(), self::ref('badge', 'NL0FC', 'Fansite Crew'), null, ['code' => 'NL0FC'], self::timing('2026-09-12T04:10:00Z', 'first_sighting', '2026-09-09T03:58:12Z')),
            self::event('01JS4T00000000000000000010', 'user.group_admin_gained', self::user(), self::group(), ['is_admin' => false], ['is_admin' => true], self::timing('2026-09-11T11:00:00Z', 'confirmed', '2026-09-10T11:00:00Z')),
            self::event('01JS4T00000000000000000009', 'user.group_joined', self::user(), self::group(), null, ['is_admin' => null], self::timing('2026-09-10T11:00:00Z', 'first_sighting', '2026-09-03T11:00:00Z')),
        ], ['state' => 'available'], self::NEXT, cost: 2);
    }

    /** PUBLIC's timeline, second page (the cursor of {@see timeline()}). */
    public static function timelinePage2(): Response
    {
        return self::stream([
            self::event(
                '01JS4T00000000000000000008',
                'user.outfit_changed',
                self::user(),
                null,
                ['figure' => 'hr-3871-35.hd-3091-1370', 'parts' => [self::part('hr', 'Hair', 3871, 'clothing_nt_shortfluffy')]],
                ['figure' => 'hr-3871-35.hd-3091-1370.ch-3942-92-1410', 'parts' => [self::part('hr', 'Hair', 3871, 'clothing_nt_shortfluffy'), self::part('ch', 'Shirt', 3942, 'clothing_r19_leatherjacket')]],
                self::timing('2026-09-09T18:02:44Z', 'confirmed', '2026-09-09T12:30:11Z'),
            ),
            self::event('01JS4T00000000000000000007', 'user.motto_changed', self::user(), null, ['motto' => 'tinkering'], ['motto' => 'building things'], self::timing('2026-09-08T08:00:00Z', 'confirmed', '2026-09-08T02:00:00Z')),
            self::event('01JS4T00000000000000000006', 'user.renamed', self::user(), null, ['name' => 'Example-Anah'], ['name' => 'Example-Ana'], self::timing('2026-09-07T08:00:00Z', 'confirmed', '2026-09-06T20:00:00Z')),
            self::event('01JS4T00000000000000000005', 'user.friend_added', self::user(), self::ref('user', 'hhnl-c0de4b12', 'Example-Tallowby'), null, ['since' => '2026-09-02T14:40:51Z'], self::timing('2026-09-02T14:40:51Z', 'first_sighting', '2026-09-01T22:05:30Z')),
            self::event('01JS4T00000000000000000004', 'user.room_acquired', self::user(), self::room(), null, ['created_at' => '2019-03-02T17:44:10Z'], self::timing('2026-08-15T09:00:00Z', 'first_sighting', '2019-03-02T17:44:10Z', '2019-03-02T17:44:10Z')),
            // The first collection: every badge then held is "first seen" at once, with no lower bound.
            ...array_map(
                static fn(array $badge): array => self::event($badge[0], 'user.badge_first_seen', self::user(), self::ref('badge', $badge[1], $badge[2]), null, ['code' => $badge[1]], self::timing('2026-08-07T09:14:02Z', 'first_sighting', null)),
                [['01JS4T00000000000000000003', 'ACH_Login100', 'Vaste klant'], ['01JS4T00000000000000000002', 'ACH_RoomEntry9', 'Kamerbezoeker IX'], ['01JS4T00000000000000000001', 'ADM', 'Habbo Staff']],
            ),
        ], ['state' => 'available'], null, cost: 2);
    }

    /** `?types=user.renamed`: the timeline narrowed to one type. */
    public static function timelineRenames(): Response
    {
        return self::stream([self::event('01JS4T00000000000000000006', 'user.renamed', self::user(), null, ['name' => 'Example-Anah'], ['name' => 'Example-Ana'], self::timing('2026-09-07T08:00:00Z', 'confirmed', '2026-09-06T20:00:00Z'))], ['state' => 'available'], null, cost: 2);
    }

    /** A `types=` filter no event matches: `known_empty` (`no-changes-observed`). */
    public static function timelineNone(): Response
    {
        return self::stream([], ['state' => 'known_empty', 'reason' => 'no-changes-observed'], null, cost: 2);
    }

    /** UNVISITED's timeline: no direct observation of the user is held (`user-not-visited`). */
    public static function timelineNotVisited(): Response
    {
        return self::unavailable(['state' => 'not_collected', 'reason' => 'user-not-visited', 'detail' => 'This user has never been observed directly.'], 2);
    }

    /**
     * The timeline with an event of a type this SDK does not know: **not** contract-valid on purpose
     * (forward compatibility). The SDK reads it as `EventType::Unrecognized`, with its `raw()` kept.
     */
    public static function timelineWithUnrecognizedType(): Response
    {
        return self::stream([self::event('01JS4T00000000000000000099', 'user.hat_tipped', self::user(), null, null, ['hat' => 'top'], self::timing('2026-09-17T08:00:00Z', 'confirmed', '2026-09-17T07:00:00Z'))], ['state' => 'available'], null, cost: 2);
    }

    // --- per-user streams ----------------------------------------------------------------------

    public static function friendEvents(): Response
    {
        return self::stream([
            self::event('01JS4F00000000000000000002', 'user.friend_removed', self::user(), self::ref('user', 'hhnl-12340000', 'Example-Copperwind'), ['since' => '2026-08-07T09:12:00Z'], null, self::timing('2026-09-14T03:20:10Z', 'missed_twice', '2026-09-07T03:11:55Z')),
            self::event('01JS4F00000000000000000001', 'user.friend_added', self::user(), self::ref('user', 'hhnl-c0de4b12', 'Example-Tallowby'), null, ['since' => '2026-09-02T14:40:51Z'], self::timing('2026-09-02T14:40:51Z', 'first_sighting', '2026-09-01T22:05:30Z')),
        ], ['state' => 'available'], null);
    }

    /** UNCOLLECTED's friend events: the own list never pulled, edges seen from the other side only (`complete: false`, `own-list-not-collected`). */
    public static function friendEventsPartial(): Response
    {
        return self::stream([
            self::event('01JS4F00000000000000000003', 'user.friend_added', self::ref('user', UserFixtures::UNCOLLECTED, 'Example-Quillbeck'), self::ref('user', 'hhnl-77ab05e3', 'Example-Mosswick'), null, ['since' => '2026-09-14T08:00:00Z'], self::timing('2026-09-14T08:00:00Z', 'first_sighting', null)),
        ], ['state' => 'available', 'complete' => false, 'reason' => 'own-list-not-collected', 'detail' => "Only edges seen on other users' lists are served."], null);
    }

    /** RECLUSE's friend or group events: the list was never pulled and no row is held (`no-baseline-pull`). */
    public static function eventsNoBaseline(): Response
    {
        return self::unavailable(['state' => 'not_collected', 'reason' => 'no-baseline-pull', 'detail' => 'The list has never been pulled, and no change is held from any side.']);
    }

    public static function groupEvents(): Response
    {
        return self::stream([
            self::event('01JS4G00000000000000000002', 'user.group_admin_gained', self::user(), self::group(), ['is_admin' => false], ['is_admin' => true], self::timing('2026-09-11T11:00:00Z', 'confirmed', '2026-09-10T11:00:00Z')),
            self::event('01JS4G00000000000000000001', 'user.group_joined', self::user(), self::group(), null, ['is_admin' => null], self::timing('2026-09-10T11:00:00Z', 'first_sighting', '2026-09-03T11:00:00Z')),
        ], ['state' => 'available'], null, 'batch');
    }

    public static function roomEvents(): Response
    {
        return self::stream([
            self::event('01JS4R00000000000000000001', 'user.room_acquired', self::user(), self::room(), null, ['created_at' => '2019-03-02T17:44:10Z'], self::timing('2026-08-15T09:00:00Z', 'first_sighting', '2019-03-02T17:44:10Z', '2019-03-02T17:44:10Z')),
        ], ['state' => 'available'], null, 'batch');
    }

    /** UNCOLLECTED's room events: the user's rooms were never collected (`rooms-not-collected`). */
    public static function roomEventsNotCollected(): Response
    {
        return self::unavailable(['state' => 'not_collected', 'reason' => 'rooms-not-collected', 'detail' => "This user's rooms have never been collected."]);
    }

    public static function names(): Response
    {
        return self::stream([self::event('01JS4N00000000000000000001', 'user.renamed', self::user(), null, ['name' => 'Example-Anah'], ['name' => 'Example-Ana'], self::timing('2026-09-07T08:00:00Z', 'confirmed', '2026-09-06T20:00:00Z'))], ['state' => 'available'], null, 'batch');
    }

    public static function mottos(): Response
    {
        return self::stream([self::event('01JS4M00000000000000000001', 'user.motto_changed', self::user(), null, ['motto' => 'tinkering'], ['motto' => 'building things'], self::timing('2026-09-08T08:00:00Z', 'confirmed', '2026-09-08T02:00:00Z'), 'archive:v1')], ['state' => 'available'], null);
    }

    /** A level-up that skips three levels between two collections. */
    public static function levels(): Response
    {
        return self::stream([self::event('01JS4L00000000000000000001', 'user.level_up', self::user(), null, ['level' => 40, 'experience' => 121000], ['level' => 43, 'experience' => 139900], self::timing('2026-09-13T04:00:00Z', 'confirmed', '2026-09-05T04:00:00Z'))], ['state' => 'available'], null, 'batch');
    }

    /** UNCOLLECTED's levels: the profile itself was never collected (`progression-not-collected`). */
    public static function levelsNotCollected(): Response
    {
        return self::unavailable(['state' => 'not_collected', 'reason' => 'progression-not-collected', 'detail' => "This user's profile has never been collected."]);
    }

    public static function outfits(): Response
    {
        return self::stream([self::event(
            '01JS4O00000000000000000001',
            'user.outfit_changed',
            self::user(),
            null,
            ['figure' => 'hr-3871-35.hd-3091-1370', 'parts' => [self::part('hr', 'Hair', 3871, 'clothing_nt_shortfluffy')]],
            ['figure' => 'hr-3871-35.hd-3091-1370.ch-3942-92-1410', 'parts' => [self::part('hr', 'Hair', 3871, 'clothing_nt_shortfluffy'), self::part('ch', 'Shirt', 3942, 'clothing_r19_leatherjacket')]],
            self::timing('2026-09-09T18:02:44Z', 'confirmed', '2026-09-09T12:30:11Z'),
        )], ['state' => 'available'], null);
    }

    // --- sessions ------------------------------------------------------------------------------

    /** PUBLIC's sessions: the open one (`endedAt` null) and a closed one. */
    public static function sessions(): Response
    {
        return self::page([
            ['started_at' => '2026-09-17T09:41:05Z', 'ended_at' => null, 'duration_s' => null, 'timing' => self::timing('2026-09-17T09:41:05Z', 'poll', '2026-09-17T09:35:05Z'), 'precision_s' => 360],
            ['started_at' => '2026-09-16T19:02:00Z', 'ended_at' => '2026-09-16T21:40:10Z', 'duration_s' => 9490, 'timing' => self::timing('2026-09-16T19:02:00Z', 'poll', '2026-09-16T18:56:00Z'), 'precision_s' => 360],
        ], self::meta('near_realtime', ['state' => 'available']), null, self::WARM);
    }

    /** RECLUSE was never in the presence set (`presence-not-tracked`). */
    public static function sessionsNotTracked(): Response
    {
        return self::unavailable(['state' => 'not_collected', 'reason' => 'presence-not-tracked', 'detail' => 'This user has never been in the presence set.']);
    }

    /** A window with no session (`no-sessions-in-range`). */
    public static function sessionsNone(): Response
    {
        return self::page([], self::meta('near_realtime', ['state' => 'known_empty', 'reason' => 'no-sessions-in-range']), null, self::WARM);
    }

    // --- groups and rooms ----------------------------------------------------------------------

    /** GROUP's member events: joined, left, admin gained, admin lost. */
    public static function memberEvents(): Response
    {
        $group = self::group();

        return self::stream([
            self::event('01JS4E00000000000000000004', 'group.admin_lost', $group, self::ref('user', 'hhnl-0a0a6c55', 'Example-Grumbleforth'), ['is_admin' => true], ['is_admin' => false], self::timing('2026-09-16T02:00:00Z', 'confirmed', '2026-09-15T02:00:00Z')),
            self::event('01JS4E00000000000000000003', 'group.member_left', $group, self::ref('user', 'hhnl-77ab05e3', 'Example-Mosswick'), ['is_admin' => null], null, self::timing('2026-09-14T02:00:00Z', 'missed_twice', null)),
            self::event('01JS4E00000000000000000002', 'group.admin_gained', $group, self::user(), ['is_admin' => false], ['is_admin' => true], self::timing('2026-09-11T11:00:00Z', 'confirmed', '2026-09-10T11:00:00Z')),
            self::event('01JS4E00000000000000000001', 'group.member_joined', $group, self::user(), null, ['is_admin' => null], self::timing('2026-09-10T11:00:00Z', 'first_sighting', '2026-09-03T11:00:00Z')),
        ], ['state' => 'available'], null, 'batch');
    }

    /** A room's renames (ROOM, or the lost room's history, which stays). */
    public static function roomNames(string $room = UserFixtures::ROOM): Response
    {
        $ref = $room === UserFixtures::LOST_ROOM ? self::ref('room', $room, 'Oud Atelier') : self::room();

        return self::stream([self::event('01JS4P00000000000000000001', 'room.renamed', $ref, null, ['name' => 'Example Gallery'], ['name' => $ref['name']], self::timing('2026-09-01T09:00:00Z', 'confirmed', '2026-08-25T09:00:00Z'))], ['state' => 'available'], null, 'batch');
    }

    /** A room's owners: acquired; for the lost room also `room.owner_lost`, served while its detail is 404. */
    public static function roomOwners(string $room = UserFixtures::ROOM): Response
    {
        $lost = $room === UserFixtures::LOST_ROOM;
        $ref = $lost ? self::ref('room', $room, 'Oud Atelier') : self::room();
        $events = [self::event('01JS4Q00000000000000000001', 'room.owner_acquired', $ref, self::user(), null, ['owner' => self::user()], self::timing('2026-08-15T09:00:00Z', 'first_sighting', null))];
        if ($lost) {
            array_unshift($events, self::event('01JS4Q00000000000000000002', 'room.owner_lost', $ref, self::user(), ['owner' => self::user()], null, self::timing('2026-09-12T09:00:00Z', 'missed_twice', '2026-09-05T09:00:00Z')));
        }

        return self::stream($events, ['state' => 'available'], null, 'batch');
    }

    // --- the activity feed ---------------------------------------------------------------------

    /** NL's feed: one event of each of its sixteen types (room.renamed framed on the owner; presence changes). */
    public static function activity(): Response
    {
        $u = self::user();
        $t = static fn(string $at): array => self::timing($at, 'confirmed', null);

        return self::stream([
            self::event('01JS4A00000000000000000016', 'user.went_offline', $u, null, ['online' => true], ['online' => false], self::timing('2026-09-17T08:16:00Z', 'poll', '2026-09-17T08:10:00Z')),
            self::event('01JS4A00000000000000000015', 'user.came_online', $u, null, ['online' => false], ['online' => true], self::timing('2026-09-17T08:15:00Z', 'poll', '2026-09-17T08:09:00Z')),
            self::event('01JS4A00000000000000000014', 'room.renamed', $u, self::room(), ['name' => 'Example Gallery'], ['name' => 'Example Showroom'], $t('2026-09-17T08:14:00Z')),
            self::event('01JS4A00000000000000000013', 'user.room_lost', $u, self::ref('room', UserFixtures::LOST_ROOM, 'Oud Atelier'), ['created_at' => null], null, self::timing('2026-09-17T08:13:00Z', 'missed_twice', null)),
            self::event('01JS4A00000000000000000012', 'user.room_acquired', $u, self::room(), null, ['created_at' => null], self::timing('2026-09-17T08:12:00Z', 'first_sighting', null)),
            self::event('01JS4A00000000000000000011', 'user.group_admin_lost', $u, self::group(), ['is_admin' => true], ['is_admin' => false], $t('2026-09-17T08:11:00Z')),
            self::event('01JS4A00000000000000000010', 'user.group_admin_gained', $u, self::group(), ['is_admin' => false], ['is_admin' => true], $t('2026-09-17T08:10:00Z')),
            self::event('01JS4A00000000000000000009', 'user.group_left', $u, self::group(), ['is_admin' => null], null, self::timing('2026-09-17T08:09:00Z', 'missed_twice', null)),
            self::event('01JS4A00000000000000000008', 'user.group_joined', $u, self::group(), null, ['is_admin' => null], self::timing('2026-09-17T08:08:00Z', 'first_sighting', null)),
            self::event('01JS4A00000000000000000007', 'user.friend_removed', $u, self::ref('user', 'hhnl-12340000', 'Example-Copperwind'), ['since' => null], null, self::timing('2026-09-17T08:07:00Z', 'missed_twice', null)),
            self::event('01JS4A00000000000000000006', 'user.friend_added', $u, self::ref('user', 'hhnl-c0de4b12', 'Example-Tallowby'), null, ['since' => '2026-09-17T08:06:00Z'], self::timing('2026-09-17T08:06:00Z', 'first_sighting', null)),
            self::event('01JS4A00000000000000000005', 'user.badge_first_seen', $u, self::ref('badge', 'NL0FC', 'Fansite Crew'), null, ['code' => 'NL0FC'], self::timing('2026-09-17T08:05:00Z', 'first_sighting', '2026-09-16T08:05:00Z')),
            self::event('01JS4A00000000000000000004', 'user.level_up', $u, null, ['level' => 42], ['level' => 43], $t('2026-09-17T08:04:00Z')),
            self::event('01JS4A00000000000000000003', 'user.renamed', $u, null, ['name' => 'Example-Anah'], ['name' => 'Example-Ana'], $t('2026-09-17T08:03:00Z')),
            self::event('01JS4A00000000000000000002', 'user.motto_changed', $u, null, ['motto' => 'tinkering'], ['motto' => 'building things'], $t('2026-09-17T08:02:00Z')),
            self::event('01JS4A00000000000000000001', 'user.outfit_changed', $u, null, ['figure' => 'hr-3871-35.hd-3091-1370'], ['figure' => 'hr-3871-35.hd-3091-1370.ch-3942-92-1410'], $t('2026-09-17T08:01:00Z')),
        ], ['state' => 'available'], null, extra: ['population' => ['scope' => 'public_profiles', 'size' => 1980000, 'as_of' => '2026-09-17T08:00:00Z']]);
    }

    /** A window with no event (`known_empty`, `no-events-in-window`). */
    public static function activityNone(): Response
    {
        return self::stream([], ['state' => 'known_empty', 'reason' => 'no-events-in-window'], null);
    }

    /** DE's feed with nothing newer than 30 minutes while the hotel is observed: `stale` (`activity-feed-lagging`), rows still served. */
    public static function activityStale(): Response
    {
        return self::stream(
            [self::event('01JS4A00000000000000000101', 'user.renamed', self::ref('user', 'hhde-5e6f7a8b', 'Example-Zahnradler'), null, ['name' => 'Example-Zahnrad'], ['name' => 'Example-Zahnradler'], self::timing('2026-09-17T07:00:00Z', 'confirmed', null))],
            ['state' => 'stale', 'reason' => 'activity-feed-lagging', 'detail' => 'Nothing newer than 30 minutes while the hotel is observed.'],
            null,
            hotel: 'de',
        );
    }

    // --- transports ----------------------------------------------------------------------------

    /** The routes described in the class description; every other route is answered by {@see UserFixtures::transport()}. */
    public static function transport(): MockTransport
    {
        $users = UserFixtures::transport();

        return new MockTransport(static function (Request $request) use ($users): Response {
            $path = (string) preg_replace('#^/v\d+#', '', (string) parse_url($request->url, PHP_URL_PATH));
            $query = MockTransport::queryOf($request);
            $u = static fn(string $id, string $sub): string => "/hotels/nl/users/{$id}/{$sub}";
            $in2030 = static fn(string $key): bool => str_starts_with((string) ($query[$key] ?? ''), '2030');
            if (preg_match('#^/hotels/nl/users/'.UserFixtures::PRIVATE.'/(timeline|names|mottos|levels|outfits|sessions|friends/events|groups/events|rooms/events)$#', $path, $m) === 1) {
                return UserFixtures::privateProfile($m[1]);
            }

            return match (true) {
                $path === $u(UserFixtures::PUBLIC, 'timeline') => match (true) {
                    ($query['cursor'] ?? null) === self::NEXT => self::timelinePage2(),
                    ($query['types'] ?? null) === 'user.renamed' => self::timelineRenames(),
                    isset($query['types']) => self::timelineNone(),
                    isset($query['since']) => self::filtered(self::timelineRows(), (string) $query['since'], null, 'no-changes-observed', 2),
                    default => self::timeline(),
                },
                $path === $u(UserFixtures::UNVISITED, 'timeline') => self::timelineNotVisited(),
                $path === $u(UserFixtures::PUBLIC, 'friends/events') => self::friendEvents(),
                $path === $u(UserFixtures::UNCOLLECTED, 'friends/events') => self::friendEventsPartial(),
                in_array($path, [$u(UserFixtures::RECLUSE, 'friends/events'), $u(UserFixtures::RECLUSE, 'groups/events')], true) => self::eventsNoBaseline(),
                $path === $u(UserFixtures::PUBLIC, 'groups/events') => self::groupEvents(),
                $path === $u(UserFixtures::PUBLIC, 'rooms/events') => self::roomEvents(),
                $path === $u(UserFixtures::UNCOLLECTED, 'rooms/events') => self::roomEventsNotCollected(),
                $path === $u(UserFixtures::PUBLIC, 'names') => self::names(),
                $path === $u(UserFixtures::PUBLIC, 'mottos') => self::mottos(),
                $path === $u(UserFixtures::PUBLIC, 'levels') => self::levels(),
                $path === $u(UserFixtures::UNCOLLECTED, 'levels') => self::levelsNotCollected(),
                $path === $u(UserFixtures::PUBLIC, 'outfits') => self::outfits(),
                $path === $u(UserFixtures::PUBLIC, 'sessions') => $in2030('from') ? self::sessionsNone() : self::sessions(),
                $path === $u(UserFixtures::RECLUSE, 'sessions') => self::sessionsNotTracked(),
                $path === '/hotels/nl/groups/'.UserFixtures::GROUP.'/members/events' => self::memberEvents(),
                in_array($path, ['/hotels/nl/rooms/'.UserFixtures::ROOM.'/names', '/hotels/nl/rooms/'.UserFixtures::LOST_ROOM.'/names'], true) => self::roomNames(explode('/', $path)[4]),
                in_array($path, ['/hotels/nl/rooms/'.UserFixtures::ROOM.'/owners', '/hotels/nl/rooms/'.UserFixtures::LOST_ROOM.'/owners'], true) => self::roomOwners(explode('/', $path)[4]),
                $path === '/hotels/nl/activity' => match (true) {
                    $in2030('since') => self::activityNone(),
                    isset($query['since']) || isset($query['types']) => self::filtered(self::rows(self::activity()), isset($query['since']) ? (string) $query['since'] : null, isset($query['types']) ? explode(',', (string) $query['types']) : null, 'no-events-in-window'),
                    default => self::activity(),
                },
                $path === '/hotels/de/activity' => self::activityStale(),
                default => $users->send($request),
            };
        });
    }

    /**
     * Every fixture by name, with the operation it answers and whether it is contract-valid (only
     * the unknown-type case is not).
     *
     * @return array<string, array{operation: string, response: Response, contractValid: bool}>
     */
    public static function all(): array
    {
        $out = [];
        foreach ([
            'timeline' => 'users.timeline', 'timelinePage2' => 'users.timeline', 'timelineRenames' => 'users.timeline', 'timelineNone' => 'users.timeline', 'timelineNotVisited' => 'users.timeline',
            'friendEvents' => 'users.friends.events', 'friendEventsPartial' => 'users.friends.events', 'eventsNoBaseline' => 'users.friends.events',
            'groupEvents' => 'users.groups.events', 'roomEvents' => 'users.rooms.events', 'roomEventsNotCollected' => 'users.rooms.events',
            'names' => 'users.names', 'mottos' => 'users.mottos', 'levels' => 'users.levels', 'levelsNotCollected' => 'users.levels', 'outfits' => 'users.outfits',
            'sessions' => 'users.sessions', 'sessionsNotTracked' => 'users.sessions', 'sessionsNone' => 'users.sessions',
            'memberEvents' => 'groups.members.events', 'roomNames' => 'rooms.names', 'roomOwners' => 'rooms.owners',
            'activity' => 'activity.feed', 'activityNone' => 'activity.feed', 'activityStale' => 'activity.feed',
        ] as $name => $operation) {
            $out[$name] = ['operation' => $operation, 'response' => self::$name(), 'contractValid' => true];
        }
        $out['roomNames(lost)'] = ['operation' => 'rooms.names', 'response' => self::roomNames(UserFixtures::LOST_ROOM), 'contractValid' => true];
        $out['roomOwners(lost)'] = ['operation' => 'rooms.owners', 'response' => self::roomOwners(UserFixtures::LOST_ROOM), 'contractValid' => true];
        $out['timelineWithUnrecognizedType'] = ['operation' => 'users.timeline', 'response' => self::timelineWithUnrecognizedType(), 'contractValid' => false];

        return $out;
    }

    // --- building blocks -----------------------------------------------------------------------

    /** @return list<array<array-key, mixed>> both timeline pages' events, newest first */
    private static function timelineRows(): array
    {
        return [...self::rows(self::timeline()), ...self::rows(self::timelinePage2())];
    }

    /** @return list<array<array-key, mixed>> a fixture's `data` rows */
    private static function rows(Response $response): array
    {
        $body = json_decode($response->body, true);
        $rows = is_array($body) && is_array($body['data'] ?? null) ? $body['data'] : [];

        return array_values(array_filter($rows, 'is_array'));
    }

    /**
     * A stream's rows filtered as the server would (`since` on `timing.detected_at`, `types`), one
     * page; `known_empty` with `$emptyReason` when nothing is left.
     *
     * @param list<array<array-key, mixed>> $rows
     * @param list<string>|null              $types
     */
    private static function filtered(array $rows, ?string $since, ?array $types, string $emptyReason, int $cost = 1): Response
    {
        $kept = array_values(array_filter($rows, static function (array $row) use ($since, $types): bool {
            $detected = is_array($row['timing'] ?? null) && is_string($row['timing']['detected_at'] ?? null) ? $row['timing']['detected_at'] : '';

            return ($since === null || $detected >= $since) && ($types === null || in_array($row['type'] ?? null, $types, true));
        }));

        return self::stream($kept, $kept === [] ? ['state' => 'known_empty', 'reason' => $emptyReason] : ['state' => 'available'], null, cost: $cost);
    }

    /** @return array<string, string|null> */
    private static function user(): array
    {
        return self::ref('user', UserFixtures::PUBLIC, 'Example-Ana');
    }

    /** @return array<string, string|null> */
    private static function group(): array
    {
        return self::ref('group', UserFixtures::GROUP, 'Example Guild', 'b0503Xs09114s05013s19114');
    }

    /** @return array<string, string|null> */
    private static function room(): array
    {
        return self::ref('room', UserFixtures::ROOM, 'Example Showroom');
    }

    /**
     * A group ref always carries `badge_code` (null for a group never discovered); the other kinds have none.
     *
     * @return array<string, string|null>
     */
    private static function ref(string $kind, string $id, string $name, ?string $badgeCode = null): array
    {
        return $kind === 'group' ? ['kind' => $kind, 'id' => $id, 'hotel' => 'nl', 'name' => $name, 'badge_code' => $badgeCode] : ['kind' => $kind, 'id' => $id, 'hotel' => 'nl', 'name' => $name];
    }

    /** @return array<string, mixed> */
    private static function timing(string $detected, string $basis, ?string $earliest, ?string $occurred = null): array
    {
        return ['detected_at' => $detected, 'occurred_at' => $occurred, 'basis' => $basis, 'earliest' => $earliest, 'latest' => $detected];
    }

    /** @return array<string, mixed> */
    private static function part(string $part, string $name, int $set, string $classname): array
    {
        return ['part' => $part, 'part_name' => $name, 'set_id' => $set, 'colors' => ['1E1E1E'], 'furni' => ['kind' => 'clothing', 'id' => $classname, 'name' => $classname], 'furni_candidates' => [['kind' => 'clothing', 'id' => $classname, 'name' => $classname]], 'capabilities' => ['tradeable' => false, 'ltd' => false, 'nft' => false]];
    }

    /**
     * @param array<string, mixed>|null $subject
     * @param array<string, mixed>|null $object
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @param array<string, mixed>      $timing
     *
     * @return array<string, mixed>
     */
    private static function event(string $id, string $type, ?array $subject, ?array $object, ?array $before, ?array $after, array $timing, string $source = 'furni'): array
    {
        return ['id' => $id, 'revision' => 1, 'type' => $type, 'hotel' => $subject['hotel'] ?? 'nl', 'subject' => $subject, 'object' => $object, 'before' => $before, 'after' => $after, 'timing' => $timing, 'provenance' => ['kind' => 'observed', 'source' => $source]];
    }

    /**
     * @param array<string, mixed> $availability
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function meta(string $cadence, array $availability, string $hotel = 'nl', array $extra = []): array
    {
        return ['generated_at' => '2026-09-17T10:15:02Z', 'hotel' => $hotel,
            'freshness' => ['as_of' => '2026-09-17T10:13:00Z', 'as_of_kind' => 'observed', 'cadence_class' => $cadence, 'cadence_s' => null, 'next_expected_at' => null, 'age_s' => 122],
            'provenance' => ['default' => 'observed'], 'availability' => $availability] + $extra;
    }

    /**
     * @param list<array<array-key, mixed>> $events
     * @param array<string, mixed>           $availability
     * @param array<string, mixed>           $extra
     */
    private static function stream(array $events, array $availability, ?string $next, string $cadence = 'warm', int $cost = 1, string $hotel = 'nl', array $extra = []): Response
    {
        return self::page($events, self::meta($cadence, $availability, $hotel, $extra), $next, $cadence === 'batch' ? self::BATCH : self::WARM, $cost);
    }

    /**
     * @param list<array<array-key, mixed>> $rows
     * @param array<string, mixed>           $meta
     */
    private static function page(array $rows, array $meta, ?string $next, string $cacheControl, int $cost = 1): Response
    {
        return self::answer($rows, $meta + ['page' => ['count' => count($rows), 'limit' => 50, 'next_cursor' => $next]], $cacheControl, $cost);
    }

    /** @param array<string, mixed> $availability */
    private static function unavailable(array $availability, int $cost = 1): Response
    {
        return self::answer(null, self::meta('warm', $availability), self::WARM, $cost);
    }

    /** @param array<string, mixed> $meta */
    private static function answer(mixed $data, array $meta, string $cacheControl, int $cost = 1): Response
    {
        $body = ['data' => $data, 'meta' => $meta];

        return MockResponse::json(200, $body, ['X-RateLimit-Cost' => (string) $cost, 'Cache-Control' => $cacheControl, 'ETag' => 'W/"c-'.md5((string) json_encode($body)).'"']);
    }
}
