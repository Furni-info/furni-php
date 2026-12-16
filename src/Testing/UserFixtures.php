<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Contract-valid answers for tests: users, groups, rooms and achievements, as real responses
 * (status, headers, JSON body) for {@see MockTransport}, so a site's profile, group and room pages
 * run through the SDK's real query path without the network. The SDK's contract suite validates
 * every one of them against the contract.
 *
 * ```php
 * $client = Furni::client('test-key', transport: UserFixtures::transport());
 * $nl = $client->hotel(Hotel::NL);
 * $nl->users()->item(UserFixtures::PUBLIC)->get();            // an enriched public profile
 * $nl->users()->item(UserFixtures::PRIVATE)->badges()->page(); // throws PrivateProfileException
 *
 * $client = Furni::client('test-key', transport: (new MockTransport())->push(UserFixtures::friendsHidden()));
 * ```
 *
 * Coverage (the case list the reference fansite renders):
 * - users: an enriched public user, `progression-not-collected`, `user-not-visited`, a private
 *   user (a 200 card and a 403 on every subresource), a resolve answered live (`habbo_live`), and
 *   online status null (unknown, never offline) for the private user and {@see ONLINE_UNKNOWN};
 * - friends: complete, `hidden-or-empty` (indeterminate), `own-list-not-collected` (partial),
 *   `list-not-repulled` (stale), a filter matching nothing (`no-match`);
 * - badges: `badges-not-collected`, collected today (every `timing.earliest` null), `no-badges`;
 * - rooms: `rooms-not-collected`, `no-rooms`;
 * - groups: a complete walk, partial members, no walk, and the member sort bound (400);
 * - rooms: an undiscovered group (a bare ref), a lost room (404 while its ratings are served),
 *   ratings `no-snapshots-in-range`.
 *
 * Values are illustrations from schemas 02 and 03, never claims about real users. Every answer is
 * NL.
 */
final class UserFixtures
{
    /** An enriched public user (Example-Ana): every deep group collected. */
    public const PUBLIC = 'hhnl-9f1c2a7e';

    /** A visited user whose profile itself was never collected; own lists never pulled. */
    public const UNCOLLECTED = 'hhnl-3c4d5e6f';

    /** A user known only from other users' lists: never visited. */
    public const UNVISITED = 'hhnl-7a8b9c0d';

    /** A user whose friend list Habbo returns empty (hidden or none), with no badges and no rooms. */
    public const RECLUSE = 'hhnl-1e2f3a4b';

    /** A user Furni.info did not hold until a live resolve (`Example-Brightfern`): the card only, never visited. */
    public const LIVE = 'hhnl-5d6e7f80';

    /** A private profile: Habbo's reduced card (selected badges included), `online` and `gender` null; every subresource is 403. */
    public const PRIVATE = 'hhnl-0b5e7d19';

    /**
     * A public user whose public status the API has not confirmed within 24 hours: `online`,
     * `last_seen_online_at` and `activity_class` null on the card; `/presence` and `/sessions`
     * `not_collected` (`public-status-unconfirmed`). Unknown, never offline.
     */
    public const ONLINE_UNKNOWN = 'hhnl-6c7d8e9f';

    /** A group with a complete member walk. */
    public const GROUP = 'g-hhnl-4f26b1c0';

    /** A group with members seen but no complete walk. */
    public const PARTIAL_GROUP = 'g-hhnl-5a6b7c8d';

    /** A group never walked: no counts, no members seen. */
    public const UNWALKED_GROUP = 'g-hhnl-9e0f1a2b';

    /** A room with an owner card and a rename. */
    public const ROOM = 'r-hhnl-88aa3d21';

    /** A room whose group was never discovered (a bare `GroupRef`). */
    public const ROOM_UNDISCOVERED_GROUP = 'r-hhnl-3b4c5d6e';

    /** A room no longer held: the detail is 404, its ratings are still served. */
    public const LOST_ROOM = 'r-hhnl-7f8a9b0c';

    private const WARM = 'public, max-age=300, s-maxage=300, stale-while-revalidate=600';

    private const NEAR = 'public, max-age=60, s-maxage=60, stale-while-revalidate=60';

    private const BATCH = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=3600';

    private const PRIVATE_NO_STORE = 'private, no-store';

    private const HOTELS = ['nl', 'com', 'de', 'es', 'fr', 'fi', 'it', 'br', 'tr'];

    private function __construct() {}

    // --- users ---------------------------------------------------------------------------------

    /** `Example-Ana` resolved from held data. */
    public static function resolve(): Response
    {
        return self::answer(['ref' => self::ref('user', self::PUBLIC, 'Example-Ana'), 'card' => self::card(self::PUBLIC, 'Example-Ana')], self::meta(self::fresh('2026-09-17T09:58:21Z', 'near_realtime'), self::RESOLVE_PROVENANCE), self::NEAR);
    }

    /** A name Furni.info did not hold, answered by a live lookup at Habbo: `source: habbo_live`, cost 2. */
    public static function resolveLive(): Response
    {
        $card = ['observations' => ['first_seen_at' => '2026-09-17T10:15:01Z', 'last_seen_at' => '2026-09-17T10:15:01Z', 'last_changed_at' => null, 'last_seen_online_at' => null] + self::observations()] + self::card(self::LIVE, 'Example-Brightfern');

        return self::answer(['ref' => self::ref('user', self::LIVE, 'Example-Brightfern'), 'card' => $card], self::meta(self::fresh('2026-09-17T10:15:01Z', 'near_realtime'), ['source' => 'habbo_live'] + self::RESOLVE_PROVENANCE), self::NEAR, cost: 2);
    }

    /** The enriched public profile: every deep group collected. */
    public static function profile(): Response
    {
        return self::answer(self::card(self::PUBLIC, 'Example-Ana') + [
            'progression' => ['level' => 41, 'level_percent' => 62, 'experience' => 128400, 'star_gems' => 12, 'last_access_at' => '2026-09-17T09:55:02Z', 'as_of' => '2026-09-17T09:58:21Z'],
            'selected_badges' => [['kind' => 'badge', 'id' => 'ACH_Login100', 'name' => 'Vaste klant', 'image' => ['state' => 'available', 'format' => 'gif']]],
            'counts' => ['friends' => 212, 'groups' => 9, 'badges' => 497, 'rooms' => 14, 'as_of' => '2026-09-17T09:58:21Z'],
            'collected' => ['profile_at' => '2026-09-17T09:58:21Z', 'badges_at' => '2026-09-16T04:10:00Z', 'rooms_at' => '2026-09-15T22:41:09Z', 'achievements_at' => '2026-09-16T04:11:30Z'],
        ], self::meta(self::fresh('2026-09-17T10:13:40Z', 'warm'), self::PROFILE_PROVENANCE, ['state' => 'available', 'groups' => ['progression' => ['state' => 'available'], 'counts' => ['state' => 'available']]]), self::WARM);
    }

    /**
     * A visited user whose profile was never collected: `progression` and `selectedBadges` null with
     * `progression-not-collected`; `counts` partial (`own-list-not-collected`: lower bounds).
     */
    public static function profileProgressionNotCollected(): Response
    {
        return self::answer(self::card(self::UNCOLLECTED, 'Example-Quillbeck') + [
            'progression' => null, 'selected_badges' => null,
            'counts' => ['friends' => 3, 'groups' => 1, 'badges' => null, 'rooms' => null, 'as_of' => '2026-09-14T08:00:00Z'],
            'collected' => ['profile_at' => null, 'badges_at' => '2026-09-17T06:00:00Z', 'rooms_at' => null, 'achievements_at' => null],
        ], self::meta(self::fresh('2026-09-17T06:00:00Z', 'warm'), self::PROFILE_PROVENANCE, ['state' => 'available', 'groups' => [
            'progression' => ['state' => 'not_collected', 'reason' => 'progression-not-collected'],
            'selected_badges' => ['state' => 'not_collected', 'reason' => 'progression-not-collected'],
            'counts' => ['state' => 'available', 'complete' => false, 'reason' => 'own-list-not-collected'],
        ]]), self::WARM);
    }

    /**
     * The user a live resolve just found ({@see LIVE}): the card from that lookup, every deep group
     * `user-not-visited`, so fixture mode shows the "looked up live" path end to end.
     */
    public static function profileLive(): Response
    {
        $notVisited = ['state' => 'not_collected', 'reason' => 'user-not-visited'];
        $card = ['observations' => ['first_seen_at' => '2026-09-17T10:15:01Z', 'last_seen_at' => '2026-09-17T10:15:01Z', 'last_changed_at' => null, 'last_seen_online_at' => null] + self::observations()] + self::card(self::LIVE, 'Example-Brightfern');

        return self::answer(
            $card + ['progression' => null, 'selected_badges' => null, 'counts' => null, 'collected' => ['profile_at' => null, 'badges_at' => null, 'rooms_at' => null, 'achievements_at' => null]],
            self::meta(self::fresh('2026-09-17T10:15:01Z', 'warm'), self::PROFILE_PROVENANCE, ['state' => 'available', 'groups' => ['progression' => $notVisited, 'selected_badges' => $notVisited, 'counts' => $notVisited]]),
            self::WARM,
        );
    }

    /** A collected user whose friend list is hidden or empty: `counts.friends` null (never 0), no badges, no rooms. */
    public static function profileRecluse(): Response
    {
        return self::answer(self::card(self::RECLUSE, 'Example-Lanternmoss') + [
            'progression' => ['level' => 3, 'level_percent' => 10, 'experience' => 420, 'star_gems' => 0, 'last_access_at' => '2026-09-15T11:00:00Z', 'as_of' => '2026-09-15T12:00:00Z'],
            'selected_badges' => [],
            'counts' => ['friends' => null, 'groups' => 0, 'badges' => 0, 'rooms' => 0, 'as_of' => '2026-09-15T12:00:00Z'],
            'collected' => ['profile_at' => '2026-09-15T12:00:00Z', 'badges_at' => '2026-09-15T12:00:00Z', 'rooms_at' => '2026-09-15T12:00:00Z', 'achievements_at' => null],
        ], self::meta(self::fresh('2026-09-15T12:00:00Z', 'warm'), self::PROFILE_PROVENANCE, ['state' => 'available', 'groups' => ['progression' => ['state' => 'available'], 'counts' => ['state' => 'available']]]), self::WARM);
    }

    /** A user known only from other users' lists: every deep group `user-not-visited`. */
    public static function profileNotVisited(): Response
    {
        $notVisited = ['state' => 'not_collected', 'reason' => 'user-not-visited'];

        return self::answer(self::card(self::UNVISITED, 'Example-Fernwhistle') + [
            'progression' => null, 'selected_badges' => null, 'counts' => null,
            'collected' => ['profile_at' => null, 'badges_at' => null, 'rooms_at' => null, 'achievements_at' => null],
        ], self::meta(self::fresh('2026-09-12T18:20:00Z', 'warm'), self::PROFILE_PROVENANCE, ['state' => 'available', 'groups' => ['progression' => $notVisited, 'selected_badges' => $notVisited, 'counts' => $notVisited]]), self::WARM);
    }

    /** A private profile: a 200 with the card only, every deep group `private-profile`; `private, no-store`, no ETag. */
    public static function profilePrivate(): Response
    {
        $private = ['state' => 'not_collected', 'reason' => 'private-profile'];

        return self::answer(
            // Habbo's reduced card: name, figure, motto, member_since and the selected badges;
            // online and gender null, the online-derived observations null.
            ['profile_visible' => false, 'gender' => null] + self::cardOnlineUnknown(self::PRIVATE, 'Example-Hollowquiet') + ['progression' => null, 'selected_badges' => [['kind' => 'badge', 'id' => 'ACH_Login100', 'name' => 'Vaste klant', 'image' => ['state' => 'available', 'format' => 'gif']]], 'counts' => null, 'collected' => null],
            self::meta(self::fresh('2026-09-16T20:01:12Z', 'warm'), self::PROFILE_PROVENANCE, ['state' => 'available', 'groups' => array_fill_keys(['progression', 'counts', 'collected'], $private)]),
            self::PRIVATE_NO_STORE,
            validator: false,
        );
    }

    /** Any subresource of a private user: 403 `private-profile`, no envelope, `private, no-store` (the SDK throws PrivateProfileException). */
    public static function privateProfile(string $subresource = 'badges'): Response
    {
        return MockResponse::problem(403, 'private-profile', "This Habbo has a private profile: /{$subresource} is not served; the basic card is at /v1/hotels/nl/users/".self::PRIVATE.'.', [], ['Cache-Control' => self::PRIVATE_NO_STORE]);
    }

    /**
     * {@see ONLINE_UNKNOWN}'s profile: a public card whose online status was not confirmed for 24
     * hours (`online`, `last_seen_online_at`, `activity_class` null).
     */
    public static function profileOnlineUnknown(): Response
    {
        $notVisited = ['state' => 'not_collected', 'reason' => 'user-not-visited'];

        return self::answer(self::cardOnlineUnknown(self::ONLINE_UNKNOWN, 'Example-Quietlantern') + [
            'progression' => null, 'selected_badges' => null, 'counts' => null,
            'collected' => ['profile_at' => null, 'badges_at' => null, 'rooms_at' => null, 'achievements_at' => null],
        ], self::meta(self::fresh('2026-09-15T08:20:00Z', 'warm'), self::PROFILE_PROVENANCE, ['state' => 'available', 'groups' => ['progression' => $notVisited, 'selected_badges' => $notVisited, 'counts' => $notVisited]]), self::WARM);
    }

    /**
     * {@see ONLINE_UNKNOWN}'s presence and sessions: `not_collected` (`public-status-unconfirmed`,
     * `data: null`), because the API has not confirmed the profile public within 24 h. The
     * SDK throws `DataUnavailableException`: unknown, never offline.
     */
    public static function presenceOnlineUnknown(): Response
    {
        return self::unavailable(['state' => 'not_collected', 'reason' => 'public-status-unconfirmed', 'detail' => 'The API has not confirmed this profile public within the last 24 hours.'], ['default' => 'observed', 'fields' => ['tracking' => 'derived']]);
    }

    /** An object answer whose `online` is null (`bool|null`): the state is unknown, never offline. */
    public static function presenceOnlineNull(): Response
    {
        return self::answer(
            ['habbo_id' => self::PUBLIC, 'online' => null, 'last_seen_online_at' => null, 'session_started_at' => null,
                'timing' => self::timing('2026-09-17T10:13:40Z', 'poll', '2026-09-17T10:07:40Z'), 'tracking' => 'sweep'],
            self::meta(['cadence_s' => 360] + self::fresh('2026-09-17T10:13:40Z', 'near_realtime'), ['default' => 'observed', 'fields' => ['tracking' => 'derived']]),
            self::NEAR,
        );
    }

    public static function presence(): Response
    {
        return self::answer(
            ['habbo_id' => self::PUBLIC, 'online' => true, 'last_seen_online_at' => '2026-09-17T10:13:40Z', 'session_started_at' => '2026-09-17T09:41:05Z',
                'timing' => self::timing('2026-09-17T10:13:40Z', 'poll', '2026-09-17T10:07:40Z'), 'tracking' => 'minute'],
            self::meta(['cadence_s' => 360] + self::fresh('2026-09-17T10:13:40Z', 'near_realtime'), ['default' => 'observed', 'fields' => ['tracking' => 'derived']]),
            self::NEAR,
        );
    }

    /** The current figure: an untradeable item, a base part and a priced item; valued once per classname. */
    public static function outfit(): Response
    {
        return self::answer(
            ['habbo_id' => self::PUBLIC, 'figure' => 'hr-3871-35.hd-3091-1370.ch-3942-92-1410', 'gender' => 'M', 'parts' => [
                ['part' => 'hr', 'part_name' => 'Hair', 'set_id' => 3871, 'colors' => ['F6D059'], 'furni' => ['kind' => 'clothing', 'id' => 'clothing_nt_shortfluffy', 'name' => 'Slordige Haarkuif'], 'furni_candidates' => [['kind' => 'clothing', 'id' => 'clothing_nt_shortfluffy', 'name' => 'Slordige Haarkuif']], 'capabilities' => ['tradeable' => false, 'ltd' => false, 'nft' => false], 'price' => null],
                ['part' => 'hd', 'part_name' => 'Face', 'set_id' => 3091, 'colors' => ['FFCB98'], 'furni' => null, 'furni_candidates' => [], 'capabilities' => null, 'price' => null],
                ['part' => 'ch', 'part_name' => 'Shirt', 'set_id' => 3942, 'colors' => ['1E1E1E', 'C0392B'], 'furni' => ['kind' => 'clothing', 'id' => 'clothing_r19_leatherjacket', 'name' => 'Leren Jack'], 'furni_candidates' => [['kind' => 'clothing', 'id' => 'clothing_r19_leatherjacket', 'name' => 'Leren Jack']], 'capabilities' => ['tradeable' => true, 'ltd' => false, 'nft' => false],
                    'price' => ['hotel' => 'nl', 'state' => 'priced', 'current_price' => 380, 'average_price' => 372, 'sold_count' => null, 'open_offers' => 12, 'freshness' => ['as_of' => '2026-09-17T10:11:00Z', 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => 300, 'next_expected_at' => null, 'age_s' => 242, 'verified_at' => null]]],
            ], 'valuation' => ['hotel' => 'nl', 'total' => 380, 'total_reason' => null, 'priced_parts' => 1, 'unpriced_parts' => 2, 'as_of' => '2026-09-17T10:11:00Z'], 'timing' => self::timing('2026-09-10T18:02:44Z', 'confirmed', '2026-09-10T12:30:11Z')],
            self::meta(self::fresh('2026-09-17T10:11:00Z', 'near_realtime'), ['default' => 'fact', 'groups' => ['valuation' => 'derived'], 'fields' => ['parts[].capabilities' => 'derived']], extra: ['method' => ['name' => 'outfit-valuation', 'version' => '2026.09', 'url' => 'https://furni.info/docs/methods/outfit-valuation']]),
            self::NEAR,
        );
    }

    public static function wardrobe(): Response
    {
        return self::page([
            ['furni' => ['kind' => 'clothing', 'id' => 'clothing_r19_leatherjacket', 'name' => 'Leren Jack'], 'furni_candidates' => [['kind' => 'clothing', 'id' => 'clothing_r19_leatherjacket', 'name' => 'Leren Jack']], 'part' => 'ch', 'set_id' => 3942, 'colors' => ['1E1E1E'], 'first_seen_at' => '2026-09-10T18:02:44Z', 'worn_now' => true],
            ['furni' => null, 'furni_candidates' => [], 'part' => 'hd', 'set_id' => 3091, 'colors' => [], 'first_seen_at' => '2026-08-07T09:12:00Z', 'worn_now' => true],
        ], self::meta(self::fresh('2026-09-10T18:02:44Z', 'warm'), ['default' => 'fact', 'fields' => ['first_seen_at' => 'observed', 'worn_now' => 'derived']], extra: [
            'coverage' => ['dataset' => 'wardrobe', 'hotels' => self::HOTELS, 'since' => '2026-08-07', 'cadence_class' => 'warm', 'note' => 'Items worn only while the user was not observed are unknown.']]), 100, total: null);
    }

    /** Two badges: one among the first collected (`timing.earliest` null), one bounded from below. */
    public static function badges(): Response
    {
        return self::page(
            [self::badge('ACH_Login100', 'Vaste klant', '2026-08-07T09:14:02Z', null, ['base' => 'ACH_Login', 'level' => 100], 'common', true), self::badge('NL0FC', 'Fansite Crew', '2026-09-16T04:10:00Z', '2026-09-09T03:58:12Z', null, 'rare', false)],
            self::meta(self::fresh('2026-09-16T04:10:00Z', 'warm'), self::BADGE_PROVENANCE),
            100,
            total: 497,
        );
    }

    /** A user whose badges were first collected today: every badge "first seen today", every `timing.earliest` null. */
    public static function badgesCollectedToday(): Response
    {
        return self::page(
            [self::badge('ACH_Login10', 'Vaste klant', '2026-09-17T06:00:00Z', null, ['base' => 'ACH_Login', 'level' => 10], null, false), self::badge('ADM', 'Habbo Staff', '2026-09-17T06:00:00Z', null, null, 'legendary', true)],
            self::meta(self::fresh('2026-09-17T06:00:00Z', 'warm'), self::BADGE_PROVENANCE),
            100,
            total: 2,
        );
    }

    /** The full set was never collected (`badges-not-collected`): no data (the SDK throws DataUnavailableException). */
    public static function badgesNotCollected(): Response
    {
        return self::unavailable(['state' => 'not_collected', 'reason' => 'badges-not-collected', 'detail' => "This user's badges have never been collected."], self::BADGE_PROVENANCE);
    }

    /** Collected, and none (`known_empty` `no-badges`). */
    public static function badgesNone(): Response
    {
        return self::page([], self::meta(self::fresh('2026-09-16T04:10:00Z', 'warm'), self::BADGE_PROVENANCE, ['state' => 'known_empty', 'reason' => 'no-badges']), 100, total: 0);
    }

    public static function achievements(): Response
    {
        return self::answer(['total_score' => 8120, 'achievements' => [
            ['achievement' => ['kind' => 'achievement', 'id' => '12', 'hotel' => 'nl', 'name' => 'Kamerbezoeker'], 'name' => 'Kamerbezoeker', 'category' => 'explore', 'level' => 9, 'score' => 1420, 'max_level' => 10, 'next_level_score' => 2000, 'observed_at' => '2026-09-16T04:11:30Z'],
        ]], self::meta(self::fresh('2026-09-16T04:11:30Z', 'batch'), ['default' => 'fact', 'fields' => ['achievements.observed_at' => 'observed']], extra: ['page' => ['count' => 1, 'limit' => 100, 'next_cursor' => null, 'total' => 1]]), self::BATCH);
    }

    /** The own list pulled and edges held: complete. */
    public static function friends(): Response
    {
        return self::page(
            [self::friend('hhnl-77ab05e3', 'Example-Mosswick', false, '2026-08-07T09:12:00Z'), self::friend('hhnl-c0de4b12', 'Example-Tallowby', true, '2026-09-02T14:40:51Z')],
            self::meta(self::fresh('2026-09-17T09:58:21Z', 'warm'), self::FRIEND_PROVENANCE),
            100,
            total: 2,
        );
    }

    /** Own list pulled, no edge: `indeterminate` `hidden-or-empty`. `emptiness()` is Indeterminate, never "no friends". */
    public static function friendsHidden(): Response
    {
        return self::page([], self::meta(self::fresh('2026-09-15T12:00:00Z', 'warm'), self::FRIEND_PROVENANCE, ['state' => 'indeterminate', 'reason' => 'hidden-or-empty', 'detail' => 'Habbo returns an empty list for hidden lists and for users without friends alike.']), 100, total: null);
    }

    /** Own list never pulled: the edges other users' lists show, `complete: false` `own-list-not-collected`, no total. */
    public static function friendsPartial(): Response
    {
        return self::page(
            [self::friend('hhnl-77ab05e3', 'Example-Mosswick', false, '2026-09-14T08:00:00Z')],
            self::meta(self::fresh('2026-09-14T08:00:00Z', 'warm'), self::FRIEND_PROVENANCE, ['state' => 'available', 'complete' => false, 'reason' => 'own-list-not-collected', 'detail' => 'Only edges seen on other users\' lists are served.']),
            100,
            total: null,
        );
    }

    /** Not re-pulled for more than 30 days while the user was active: `stale` `list-not-repulled`, rows still served. */
    public static function friendsStale(): Response
    {
        return self::page(
            [self::friend('hhnl-c0de4b12', 'Example-Tallowby', true, '2026-08-02T14:40:51Z')],
            self::meta(self::fresh('2026-08-10T09:58:21Z', 'warm'), self::FRIEND_PROVENANCE, ['state' => 'stale', 'reason' => 'list-not-repulled', 'detail' => 'The list was last pulled more than 30 days ago.']),
            100,
            total: 1,
        );
    }

    /** A complete list that the filter empties (`?online=true`): `known_empty` `no-match`. */
    public static function friendsNoMatch(): Response
    {
        return self::page([], self::meta(self::fresh('2026-09-17T09:58:21Z', 'warm'), self::FRIEND_PROVENANCE, ['state' => 'known_empty', 'reason' => 'no-match']), 100, total: 0);
    }

    public static function groups(): Response
    {
        return self::page(
            [['group' => self::groupSummary(self::GROUP, 'Crime Club', 1834, '2026-09-14T02:00:00Z'), 'is_admin' => true, 'member_account_created_at' => '2004-08-14T12:01:33Z', 'since' => '2026-08-07T11:00:00Z']],
            self::meta(self::fresh('2026-09-17T09:58:21Z', 'warm'), ['default' => 'fact', 'fields' => ['since' => 'observed', 'group.member_count' => 'observed']]),
            50,
            total: 1,
        );
    }

    public static function rooms(): Response
    {
        return self::page([self::roomSummary(self::ROOM, 'Example Showroom', null)], self::meta(self::fresh('2026-09-15T22:41:09Z', 'batch'), self::ROOM_PROVENANCE), 50, total: 1);
    }

    /** Rooms never collected for this user (`rooms-not-collected`): no data, never "no rooms". */
    public static function roomsNotCollected(): Response
    {
        return self::unavailable(['state' => 'not_collected', 'reason' => 'rooms-not-collected', 'detail' => "This user's rooms have never been collected."], self::ROOM_PROVENANCE);
    }

    /** Collected, and none (`known_empty` `no-rooms`). */
    public static function roomsNone(): Response
    {
        return self::page([], self::meta(self::fresh('2026-09-15T22:41:09Z', 'batch'), self::ROOM_PROVENANCE, ['state' => 'known_empty', 'reason' => 'no-rooms']), 50, total: 0);
    }

    // --- groups --------------------------------------------------------------------------------

    /** A group with a complete walk: counts, an inferred owner. */
    public static function group(): Response
    {
        return self::answer(
            self::groupSummary(self::GROUP, 'Crime Club', 1834, '2026-09-14T02:00:00Z') + ['counts' => ['members' => 1834, 'admins' => 6, 'online_members' => null, 'as_of' => '2026-09-14T02:00:00Z'], 'inferred_owner' => self::ref('user', 'hhnl-0a0a6c55', 'Example-Grumbleforth')],
            self::meta(self::fresh('2026-08-07T11:00:00Z', 'batch'), self::GROUP_PROVENANCE, ['state' => 'available', 'groups' => ['counts' => ['state' => 'available']]]),
            self::WARM,
        );
    }

    /** A group never walked: `counts` null (`not_collected` `no-complete-walk`), no member count, no owner. */
    public static function groupNoWalk(): Response
    {
        return self::answer(
            self::groupSummary(self::UNWALKED_GROUP, 'Lounge', null, null) + ['counts' => null, 'inferred_owner' => null],
            self::meta(self::fresh('2026-09-01T09:00:00Z', 'batch'), self::GROUP_PROVENANCE, ['state' => 'available', 'groups' => ['counts' => ['state' => 'not_collected', 'reason' => 'no-complete-walk']]]),
            self::WARM,
        );
    }

    /** The members of a complete walk, with the total. */
    public static function members(): Response
    {
        return self::page(
            [self::member('hhnl-0a0a6c55', 'Example-Grumbleforth', true, '2004-02-11T09:30:00Z'), self::member(self::PUBLIC, 'Example-Ana', true, '2004-08-14T12:01:33Z')],
            self::meta(self::fresh('2026-09-14T02:00:00Z', 'batch'), self::MEMBER_PROVENANCE),
            100,
            total: 1834,
            next: 'eyJtIjoiaGhubC05ZjFjIn0',
        );
    }

    /** Members seen but no complete walk: `complete: false` `no-complete-walk`, no total. */
    public static function membersPartial(): Response
    {
        return self::page(
            [self::member('hhnl-77ab05e3', 'Example-Mosswick', false, null)],
            self::meta(self::fresh('2026-09-12T18:00:00Z', 'batch'), self::MEMBER_PROVENANCE, ['state' => 'available', 'complete' => false, 'reason' => 'no-complete-walk']),
            100,
            total: null,
        );
    }

    /** No member ever seen (`not_collected` `no-complete-walk`): no data. */
    public static function membersNoWalk(): Response
    {
        return self::unavailable(['state' => 'not_collected', 'reason' => 'no-complete-walk', 'detail' => 'No member of this group has been seen yet.'], self::MEMBER_PROVENANCE);
    }

    /** `sort=name` on a group above the member bound: 400 `invalid-parameter`, `param: sort` (the SDK throws InvalidParameterException). */
    public static function membersSortBound(): Response
    {
        return MockResponse::problem(400, 'invalid-parameter', 'sort=name is served for groups with at most 5000 known members; use since or -since.', ['param' => 'sort']);
    }

    // --- rooms ---------------------------------------------------------------------------------

    public static function room(): Response
    {
        return self::roomDetail(self::ROOM, 'Example Showroom', null);
    }

    /** A room whose group was never discovered: a bare `GroupRef` (`name` and `badge_code` null). */
    public static function roomUndiscoveredGroup(): Response
    {
        return self::roomDetail(self::ROOM_UNDISCOVERED_GROUP, 'Dakterras', ['kind' => 'group', 'id' => 'g-hhnl-6c7d8e9f', 'hotel' => 'nl', 'name' => null, 'badge_code' => null]);
    }

    /** A room no longer held: 404 (the SDK throws NotFoundException; `find()` is null), while {@see ratings()} still serves its history. */
    public static function roomLost(): Response
    {
        return MockResponse::problem(404, 'not-found', 'No current record is held for this room; its history stays on /names, /ratings and /owners.');
    }

    public static function ratings(): Response
    {
        return self::page([
            ['snapshot_date' => '2026-09-07', 'rating' => 405, 'timing' => self::timing('2026-09-07T03:00:00Z', 'snapshot', null)],
            ['snapshot_date' => '2026-09-14', 'rating' => 412, 'timing' => self::timing('2026-09-14T03:00:00Z', 'snapshot', null)],
        ], self::meta(['as_of_kind' => 'closed', 'cadence_s' => 604800] + self::fresh('2026-09-14T03:00:00Z', 'batch'), self::RATING_PROVENANCE, extra: ['coverage' => self::RATING_COVERAGE]), 104, total: null);
    }

    /** No sample in the window (`known_empty` `no-snapshots-in-range`). */
    public static function ratingsNone(): Response
    {
        return self::page([], self::meta(['as_of_kind' => 'closed', 'cadence_s' => 604800] + self::fresh('2026-09-14T03:00:00Z', 'batch'), self::RATING_PROVENANCE, ['state' => 'known_empty', 'reason' => 'no-snapshots-in-range'], ['coverage' => self::RATING_COVERAGE]), 104, total: null);
    }

    // --- achievements --------------------------------------------------------------------------

    public static function achievementCatalogue(): Response
    {
        return self::page([self::achievementSummary()], self::meta(self::fresh('2026-09-17T03:00:00Z', 'batch'), ['default' => 'fact', 'fields' => ['badge_base' => 'derived']]), 200, total: 1);
    }

    public static function achievement(): Response
    {
        return self::answer(self::achievementSummary() + [
            'badges' => [['kind' => 'badge', 'id' => 'ACH_RoomEntry1', 'name' => 'Kamerbezoeker I', 'image' => ['state' => 'available', 'format' => 'gif']]],
            'completion' => ['users_with_progress' => 16120, 'per_level' => [['level' => 1, 'users' => 210]], 'max_level_users' => 3980, 'as_of' => '2026-09-17T09:00:00Z'],
        ], self::meta(self::fresh('2026-09-17T03:00:00Z', 'batch'), ['default' => 'fact', 'fields' => ['badge_base' => 'derived', 'badges' => 'derived'], 'groups' => ['completion' => 'derived']], extra: [
            'method' => ['name' => 'achievement-completion', 'version' => '2026.09', 'url' => 'https://furni.info/docs/methods/achievement-completion'],
        ]), self::BATCH);
    }

    // --- search ---------------------------------------------------------------------------

    /**
     * `q=tallow`, in the server's ranking: an active near-miss above an idle exact match (activity
     * tier first, then similarity), a former-name hit, and a dormant hit last. With
     * `formerNames: false` the former-name hit is gone. `$limit` keeps the first hits.
     */
    public static function userSearch(bool $formerNames = true, int $limit = 10): Response
    {
        $hits = [
            ['user' => self::card('hhnl-c0de4b12', 'Example-Tallowby', 'active'), 'matched_on' => 'name', 'matched_name' => 'Example-Tallowby', 'score' => 0.83],
            ['user' => self::card('hhnl-77ab05e3', 'Example-Mosswick', 'recent'), 'matched_on' => 'former_name', 'matched_name' => 'Example-Tallowmoss', 'score' => 0.76],
            ['user' => self::card('hhnl-2b3c4d5e', 'Example-Tallow', 'idle'), 'matched_on' => 'name', 'matched_name' => 'Example-Tallow', 'score' => 1.0],
            ['user' => self::card('hhnl-6f7a8b9c', 'Example-Tallowspire', 'dormant'), 'matched_on' => 'name', 'matched_name' => 'Example-Tallowspire', 'score' => 0.71],
        ];
        if (! $formerNames) {
            $hits = array_values(array_filter($hits, static fn(array $h): bool => $h['matched_on'] === 'name'));
        }

        return self::searchPage(array_slice($hits, 0, $limit), 'users', $limit);
    }

    /** `q=guild`: a closed group with a walked size, and a normal one never walked (`member_count` null). `type` narrows them. */
    public static function groupSearch(?string $type = null, int $limit = 10): Response
    {
        $normal = ['type' => 'normal'] + self::groupSummary(self::UNWALKED_GROUP, 'Guild of Lanterns', null, null);
        $hits = [
            ['group' => self::groupSummary(self::GROUP, 'Example Guild', 1834, '2026-09-14T02:00:00Z'), 'score' => 0.88],
            ['group' => $normal, 'score' => 0.81],
        ];
        $hits = array_values(array_filter($hits, static fn(array $h): bool => $type === null || $h['group']['type'] === $type));

        return self::searchPage(array_slice($hits, 0, $limit), 'groups', $limit);
    }

    /** `q=museum`: a rated room in `Kunst`, and one never rated (`rating` null) in another category. `category` narrows them (exact). */
    public static function roomSearch(?string $category = null, int $limit = 10): Response
    {
        $annex = ['rating' => null, 'categories' => ['Chill'], 'numeric_id' => 41200733] + self::roomSummary(self::ROOM_UNDISCOVERED_GROUP, 'Museum Annex', null);
        $hits = [];
        foreach ([[self::roomSummary(self::ROOM, 'Example Showroom', null), ['Kunst'], 0.82], [$annex, ['Chill'], 0.74]] as [$room, $categories, $score]) {
            if ($category === null || in_array($category, $categories, true)) {
                $hits[] = ['room' => $room, 'score' => $score];
            }
        }

        return self::searchPage(array_slice($hits, 0, $limit), 'rooms', $limit);
    }

    /** A search that matched nothing: `known_empty` (`no-match`), an empty list. `$family` is `users`, `groups` or `rooms`. */
    public static function searchNoMatch(string $family = 'users'): Response
    {
        return self::searchPage([], $family, 10);
    }

    /** A `q` outside the contract's 2–30 (users) or 2–60 characters: 400 `invalid-parameter`, `param: q`. */
    public static function searchQueryRefused(): Response
    {
        return MockResponse::problem(400, 'invalid-parameter', 'q must be 2 to 30 characters.', ['param' => 'q']);
    }

    // --- transports ----------------------------------------------------------------------------

    /**
     * A transport answering the routes on NL:
     * - {@see PUBLIC} and its subresources (`?online=true` on friends matches nothing: `no-match`);
     * - {@see UNCOLLECTED}: profile `progression-not-collected`, friends partial, badges collected
     *   today, rooms not collected; {@see UNVISITED}: profile `user-not-visited`;
     * - {@see RECLUSE}: friends hidden or empty, no badges, no rooms;
     * - {@see PRIVATE}: the card, and 403 on every subresource;
     * - resolve `Example-Ana` (held) and `Example-Brightfern` (live), and {@see LIVE}'s profile;
     * - {@see GROUP} (complete walk; `sort=name` is the bound's 400), {@see PARTIAL_GROUP},
     *   {@see UNWALKED_GROUP};
     * - {@see ROOM}, {@see ROOM_UNDISCOVERED_GROUP}, {@see LOST_ROOM} (404, ratings served;
     *   `from=` in 2030 has no sample); the achievement catalogue and achievement 12;
     * - search: users `q=tallow` (`former_names`), groups `q=guild` (`type`), rooms `q=museum`
     *   (`category`); any other `q` is `no-match`, and a `q` shorter than 2 (or longer than the
     *   bound) is the server's 400. `limit` is honoured.
     *
     * Any other route is a 404.
     */
    public static function transport(): MockTransport
    {
        return new MockTransport(static function (Request $request): Response {
            $path = (string) preg_replace('#^/v\d+/hotels/nl#', '', (string) parse_url($request->url, PHP_URL_PATH));
            $query = MockTransport::queryOf($request);
            $u = static fn(string $id, string $sub = ''): string => "/users/{$id}{$sub}";

            $q = (string) ($query['q'] ?? '');
            $limit = (int) ($query['limit'] ?? 10);

            return match (true) {
                $path === '/users/search' => self::searchAnswer($q, 30, strtolower($q) === 'tallow' ? self::userSearch(($query['former_names'] ?? 'true') !== 'false', $limit) : null, 'users'),
                $path === '/groups/search' => self::searchAnswer($q, 60, strtolower($q) === 'guild' ? self::groupSearch($query['type'] ?? null, $limit) : null, 'groups'),
                $path === '/rooms/search' => self::searchAnswer($q, 60, strtolower($q) === 'museum' ? self::roomSearch($query['category'] ?? null, $limit) : null, 'rooms'),
                $path === '/users/resolve' => match ($query['name'] ?? null) {
                    'Example-Ana', 'pixelsmith' => self::resolve(),
                    'Example-Brightfern' => self::resolveLive(),
                    default => self::notFound('No user has that current name on this hotel.'),
                },
                $path === $u(self::PUBLIC) => self::profile(),
                $path === $u(self::PUBLIC, '/presence') => self::presence(),
                $path === $u(self::PUBLIC, '/outfit') => self::outfit(),
                $path === $u(self::PUBLIC, '/wardrobe') => self::wardrobe(),
                $path === $u(self::PUBLIC, '/badges') => self::badges(),
                $path === $u(self::PUBLIC, '/achievements') => self::achievements(),
                $path === $u(self::PUBLIC, '/friends') => ($query['online'] ?? null) === 'true' ? self::friendsNoMatch() : self::friends(),
                $path === $u(self::PUBLIC, '/groups') => self::groups(),
                $path === $u(self::PUBLIC, '/rooms') => self::rooms(),
                $path === $u(self::UNCOLLECTED) => self::profileProgressionNotCollected(),
                $path === $u(self::UNCOLLECTED, '/friends') => self::friendsPartial(),
                $path === $u(self::UNCOLLECTED, '/badges') => self::badgesCollectedToday(),
                $path === $u(self::UNCOLLECTED, '/rooms') => self::roomsNotCollected(),
                $path === $u(self::UNVISITED) => self::profileNotVisited(),
                $path === $u(self::LIVE) => self::profileLive(),
                $path === $u(self::UNVISITED, '/badges') => self::badgesNotCollected(),
                $path === $u(self::RECLUSE) => self::profileRecluse(),
                $path === $u(self::RECLUSE, '/friends') => self::friendsHidden(),
                $path === $u(self::RECLUSE, '/badges') => self::badgesNone(),
                $path === $u(self::RECLUSE, '/rooms') => self::roomsNone(),
                $path === $u(self::PRIVATE) => self::profilePrivate(),
                $path === $u(self::ONLINE_UNKNOWN) => self::profileOnlineUnknown(),
                $path === $u(self::ONLINE_UNKNOWN, '/presence'), $path === $u(self::ONLINE_UNKNOWN, '/sessions') => self::presenceOnlineUnknown(),
                str_starts_with($path, $u(self::PRIVATE, '/')) => self::privateProfile(substr($path, strlen($u(self::PRIVATE, '/')))),
                $path === '/groups/'.self::GROUP => self::group(),
                $path === '/groups/'.self::GROUP.'/members' => ($query['sort'] ?? null) === 'name' ? self::membersSortBound() : self::members(),
                $path === '/groups/'.self::PARTIAL_GROUP.'/members' => self::membersPartial(),
                $path === '/groups/'.self::UNWALKED_GROUP => self::groupNoWalk(),
                $path === '/groups/'.self::UNWALKED_GROUP.'/members' => self::membersNoWalk(),
                $path === '/rooms/'.self::ROOM => self::room(),
                $path === '/rooms/'.self::ROOM_UNDISCOVERED_GROUP => self::roomUndiscoveredGroup(),
                $path === '/rooms/'.self::LOST_ROOM => self::roomLost(),
                in_array($path, ['/rooms/'.self::ROOM.'/ratings', '/rooms/'.self::LOST_ROOM.'/ratings'], true) => str_starts_with((string) ($query['from'] ?? ''), '2030') ? self::ratingsNone() : self::ratings(),
                $path === '/achievements' => self::achievementCatalogue(),
                $path === '/achievements/12' => self::achievement(),
                default => self::notFound("UserFixtures has no answer for {$path}."),
            };
        });
    }

    /**
     * Every fixture by name, with the operation it answers and whether the pinned contract accepts
     * it. The SDK's contract suite validates the valid ones and checks that the others fail for
     * exactly the field they are ahead on (none at present).
     *
     * @return array<string, array{operation: string, response: Response, contractValid: bool}>
     */
    public static function all(): array
    {
        $out = [];
        foreach ([
            'resolve' => 'users.resolve', 'resolveLive' => 'users.resolve',
            'profile' => 'users.show', 'profileProgressionNotCollected' => 'users.show', 'profileNotVisited' => 'users.show', 'profileRecluse' => 'users.show', 'profileLive' => 'users.show',
            'privateProfile' => 'users.badges', 'presence' => 'users.presence', 'presenceOnlineNull' => 'users.presence', 'outfit' => 'users.outfit', 'wardrobe' => 'users.wardrobe',
            'badges' => 'users.badges', 'badgesCollectedToday' => 'users.badges', 'badgesNotCollected' => 'users.badges', 'badgesNone' => 'users.badges',
            'achievements' => 'users.achievements',
            'friends' => 'users.friends', 'friendsHidden' => 'users.friends', 'friendsPartial' => 'users.friends', 'friendsStale' => 'users.friends', 'friendsNoMatch' => 'users.friends',
            'groups' => 'users.groups', 'rooms' => 'users.rooms', 'roomsNotCollected' => 'users.rooms', 'roomsNone' => 'users.rooms',
            'group' => 'groups.show', 'groupNoWalk' => 'groups.show', 'members' => 'groups.members', 'membersPartial' => 'groups.members', 'membersNoWalk' => 'groups.members', 'membersSortBound' => 'groups.members',
            'room' => 'rooms.show', 'roomUndiscoveredGroup' => 'rooms.show', 'roomLost' => 'rooms.show', 'ratings' => 'rooms.ratings', 'ratingsNone' => 'rooms.ratings',
            'achievementCatalogue' => 'achievements.list', 'achievement' => 'achievements.show',
            'userSearch' => 'users.search', 'groupSearch' => 'groups.search', 'roomSearch' => 'rooms.search', 'searchNoMatch' => 'users.search', 'searchQueryRefused' => 'users.search',
        ] as $name => $operation) {
            $out[$name] = ['operation' => $operation, 'response' => self::$name(), 'contractValid' => true];
        }
        $out['profilePrivate'] = ['operation' => 'users.show', 'response' => self::profilePrivate(), 'contractValid' => true];
        $out['profileOnlineUnknown'] = ['operation' => 'users.show', 'response' => self::profileOnlineUnknown(), 'contractValid' => true];
        $out['presenceOnlineUnknown'] = ['operation' => 'users.presence', 'response' => self::presenceOnlineUnknown(), 'contractValid' => true];

        return $out;
    }

    // --- building blocks -----------------------------------------------------------------------

    private const RESOLVE_PROVENANCE = ['default' => 'fact', 'groups' => ['card.observations' => 'observed'], 'fields' => ['card.online' => 'observed']];

    private const PROFILE_PROVENANCE = ['default' => 'fact', 'groups' => ['observations' => 'observed', 'counts' => 'observed', 'collected' => 'observed'], 'fields' => ['observations.activity_class' => 'derived', 'online' => 'observed']];

    private const BADGE_PROVENANCE = ['default' => 'fact', 'fields' => ['first_seen_at' => 'observed', 'rarity_tier' => 'derived', 'achievement' => 'derived']];

    private const FRIEND_PROVENANCE = ['default' => 'fact', 'fields' => ['since' => 'observed', 'user.online' => 'observed']];

    private const ROOM_PROVENANCE = ['default' => 'fact', 'groups' => ['observations' => 'observed']];

    private const GROUP_PROVENANCE = ['default' => 'fact', 'groups' => ['observations' => 'observed', 'counts' => 'observed'], 'fields' => ['member_count' => 'observed', 'inferred_owner' => 'derived']];

    private const MEMBER_PROVENANCE = ['default' => 'fact', 'fields' => ['since' => 'observed', 'user.online' => 'observed']];

    private const RATING_PROVENANCE = ['default' => 'fact', 'fields' => ['snapshot_date' => 'observed']];

    private const RATING_COVERAGE = ['dataset' => 'room_ratings', 'hotels' => self::HOTELS, 'since' => '2026-08-10', 'cadence_class' => 'batch', 'note' => 'One sample per week; nothing between samples.'];

    /** @return array<string, mixed> */
    private static function observations(): array
    {
        return ['first_seen_at' => '2026-08-07T09:12:00Z', 'last_seen_at' => '2026-09-17T10:13:40Z', 'last_seen_online_at' => '2026-09-17T10:13:40Z', 'last_changed_at' => '2026-09-10T18:02:44Z', 'visibility_checked_at' => '2026-09-17T09:58:21Z', 'activity_class' => 'active'];
    }

    /**
     * A card whose online status could not be determined: `online`, `last_seen_online_at` and
     * `activity_class` null, and `last_seen_at` without an online sighting.
     *
     * @return array<string, mixed>
     */
    private static function cardOnlineUnknown(string $id, string $name): array
    {
        $observations = ['last_seen_online_at' => null, 'activity_class' => null, 'last_seen_at' => '2026-09-15T08:20:00Z'] + self::observations();

        return ['online' => null, 'observations' => $observations] + self::card($id, $name);
    }

    /** @return array<string, mixed> */
    private static function card(string $id, string $name, string $activity = 'active'): array
    {
        $observations = ['activity_class' => $activity] + self::observations();

        return ['habbo_id' => $id, 'hotel' => 'nl', 'name' => $name, 'figure' => 'hr-3871-35.hd-3091-1370.ch-3942-92-1410', 'motto' => 'building things', 'gender' => 'M', 'online' => $activity === 'active', 'member_since' => '2004-08-14T12:01:33Z', 'profile_visible' => true, 'observations' => $observations];
    }

    private const SEARCH = [
        'users' => ['provenance' => ['default' => 'fact', 'fields' => ['matched_on' => 'derived', 'score' => 'derived'], 'groups' => ['user.observations' => 'observed']],
            'coverage' => ['dataset' => 'name_history', 'hotels' => self::HOTELS, 'since' => '2026-08-08', 'cadence_class' => 'warm', 'note' => 'Former names are known only for renames observed since this date.'],
            'population' => ['scope' => 'tracked_users', 'size' => 1980000, 'as_of' => '2026-09-17T10:05:00Z'], 'method' => 'user-search'],
        'groups' => ['provenance' => ['default' => 'fact', 'fields' => ['score' => 'derived', 'group.member_count' => 'observed']],
            'coverage' => ['dataset' => 'groups', 'hotels' => self::HOTELS, 'since' => '2026-08-07', 'cadence_class' => 'warm', 'note' => 'Groups are known when at least one tracked member has been observed in them.'],
            'population' => ['scope' => 'discovered_groups', 'size' => 412000, 'as_of' => '2026-09-17T10:05:00Z'], 'method' => 'group-search'],
        'rooms' => ['provenance' => ['default' => 'fact', 'fields' => ['score' => 'derived'], 'groups' => ['room.observations' => 'observed']],
            'coverage' => ['dataset' => 'rooms', 'hotels' => self::HOTELS, 'since' => '2026-08-07', 'cadence_class' => 'warm', 'note' => 'Rooms are known for users whose profile has been collected in depth, and for rooms looked up by id.'],
            'population' => ['scope' => 'discovered_rooms', 'size' => 2600000, 'as_of' => '2026-09-17T10:05:00Z'], 'method' => 'room-search'],
    ];

    /** The server's order of checks: the `q` bound (400), then no match, then the hits. */
    private static function searchAnswer(string $q, int $max, ?Response $hits, string $family): Response
    {
        return match (true) {
            mb_strlen($q) < 2 || mb_strlen($q) > $max => self::searchQueryRefused(),
            $hits === null => self::searchNoMatch($family),
            default => $hits,
        };
    }

    /**
     * One bounded search page (cost 2, no cursor); empty is `known_empty` `no-match`.
     *
     * @param list<array<string, mixed>> $hits
     */
    private static function searchPage(array $hits, string $family, int $limit): Response
    {
        $s = self::SEARCH[$family];
        // Room search reads the weekly rating snapshot: batch, 604800; the others are quarter-hourly.
        $freshness = $family === 'rooms'
            ? ['as_of' => '2026-09-17T00:00:00Z', 'as_of_kind' => 'computed', 'cadence_class' => 'batch', 'cadence_s' => 604800, 'next_expected_at' => null, 'age_s' => 36302]
            : ['as_of' => '2026-09-17T10:05:00Z', 'as_of_kind' => 'computed', 'cadence_class' => 'warm', 'cadence_s' => 900, 'next_expected_at' => '2026-09-17T10:20:00Z', 'age_s' => 602];
        $meta = self::meta($freshness, $s['provenance'], $hits === [] ? ['state' => 'known_empty', 'reason' => 'no-match'] : ['state' => 'available'], [
            'coverage' => $s['coverage'], 'population' => $s['population'],
            'method' => ['name' => $s['method'], 'version' => '2026.11', 'url' => 'https://furni.info/docs/methods/'.$s['method']],
            'page' => ['count' => count($hits), 'limit' => $limit, 'next_cursor' => null],
        ]);

        return self::answer($hits, $meta, self::WARM, cost: 2);
    }

    /** @return array<string, string> */
    private static function ref(string $kind, string $id, string $name): array
    {
        return ['kind' => $kind, 'id' => $id, 'hotel' => 'nl', 'name' => $name];
    }

    /** @return array<string, mixed> */
    private static function timing(string $detected, string $basis, ?string $earliest): array
    {
        return ['detected_at' => $detected, 'occurred_at' => null, 'basis' => $basis, 'earliest' => $earliest, 'latest' => $detected];
    }

    /**
     * @param array{base: string, level: int|null}|null $achievement
     *
     * @return array<string, mixed>
     */
    private static function badge(string $code, string $name, string $firstSeen, ?string $earliest, ?array $achievement, ?string $rarity, bool $selected): array
    {
        $image = $code === 'NL0FC' ? ['state' => 'missing', 'format' => null] : ['state' => 'available', 'format' => 'gif'];

        return ['badge' => ['kind' => 'badge', 'id' => $code, 'name' => $name, 'image' => $image], 'name' => $name, 'description' => null, 'achievement' => $achievement, 'rarity_tier' => $rarity, 'first_seen_at' => $firstSeen, 'timing' => self::timing($firstSeen, 'first_sighting', $earliest), 'selected' => $selected];
    }

    /** @return array<string, mixed> */
    private static function userRef(string $id, string $name, bool $online): array
    {
        return ['kind' => 'user', 'id' => $id, 'hotel' => 'nl', 'name' => $name, 'figure' => 'hr-3871-35.hd-3091-1370', 'motto' => '', 'gender' => 'M', 'online' => $online];
    }

    /** @return array<string, mixed> */
    private static function friend(string $id, string $name, bool $online, string $since): array
    {
        return ['user' => self::userRef($id, $name, $online), 'since' => $since];
    }

    /** @return array<string, mixed> */
    private static function member(string $id, string $name, bool $admin, ?string $accountCreated): array
    {
        return ['user' => self::userRef($id, $name, false), 'is_admin' => $admin, 'member_account_created_at' => $accountCreated, 'since' => '2026-08-07T11:00:00Z'];
    }

    /** @return array<string, mixed> */
    private static function groupSummary(string $id, string $name, ?int $members, ?string $walked): array
    {
        return ['group_id' => $id, 'hotel' => 'nl', 'name' => $name, 'description' => null, 'type' => 'closed', 'badge_code' => 'b0503Xs09114s05013s19114', 'colours' => ['#1a1a1a', '#c0392b'],
            'room' => ['kind' => 'room', 'id' => self::ROOM, 'hotel' => 'nl', 'name' => 'CC HQ'], 'member_count' => $members, 'observations' => ['first_seen_at' => '2026-08-07T11:00:00Z', 'member_count_as_of' => $walked]];
    }

    /**
     * @param array<string, mixed>|null $group
     *
     * @return array<string, mixed>
     */
    private static function roomSummary(string $id, string $name, ?array $group): array
    {
        return ['room_id' => $id, 'numeric_id' => 39616466, 'hotel' => 'nl', 'name' => $name, 'description' => null, 'owner' => self::ref('user', self::PUBLIC, 'Example-Ana'), 'group' => $group,
            'created_at' => '2019-03-02T17:44:10Z', 'rating' => 412, 'tags' => ['museum'], 'categories' => ['Kunst'], 'max_visitors' => 25, 'thumbnail_url' => null,
            'observations' => ['first_seen_at' => null, 'last_seen_at' => '2026-09-15T22:41:09Z', 'rating_as_of' => '2026-09-15T22:41:09Z']];
    }

    /** @param array<string, mixed>|null $group */
    private static function roomDetail(string $id, string $name, ?array $group): Response
    {
        return self::answer(
            self::roomSummary($id, $name, $group) + ['owner_card' => self::card(self::PUBLIC, 'Example-Ana'), 'rename_count' => 1, 'previous_name' => 'Example Gallery'],
            self::meta(self::fresh('2026-09-15T22:41:09Z', 'batch'), ['default' => 'fact', 'groups' => ['observations' => 'observed', 'owner_card.observations' => 'observed'], 'fields' => ['rename_count' => 'observed', 'previous_name' => 'observed', 'owner_card.online' => 'observed']]),
            self::WARM,
        );
    }

    /** @return array<string, mixed> */
    private static function achievementSummary(): array
    {
        return ['achievement_id' => 12, 'hotel' => 'nl', 'name' => 'Kamerbezoeker', 'category' => 'explore', 'state' => 'enabled', 'created_at' => '2010-01-12T00:00:00Z',
            'levels' => [['level' => 1, 'required_score' => 10], ['level' => 10, 'required_score' => 5000]], 'badge_base' => 'ACH_RoomEntry'];
    }

    /** @return array<string, mixed> */
    private static function fresh(string $asOf, string $cadenceClass): array
    {
        return ['as_of' => $asOf, 'as_of_kind' => 'observed', 'cadence_class' => $cadenceClass, 'cadence_s' => null, 'next_expected_at' => null, 'age_s' => 600];
    }

    /**
     * @param array<string, mixed> $freshness
     * @param array<string, mixed> $provenance
     * @param array<string, mixed> $availability
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function meta(array $freshness, array $provenance, array $availability = ['state' => 'available'], array $extra = []): array
    {
        return ['generated_at' => '2026-09-17T10:15:02Z', 'hotel' => 'nl', 'freshness' => $freshness, 'provenance' => $provenance, 'availability' => $availability] + $extra;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed>       $meta
     */
    private static function page(array $rows, array $meta, int $limit, ?int $total, ?string $next = null): Response
    {
        $page = ['count' => count($rows), 'limit' => $limit, 'next_cursor' => $next];
        if ($total !== null) {
            $page['total'] = $total;
        }

        return self::answer($rows, $meta + ['page' => $page], self::WARM);
    }

    /**
     * A `data: null` answer (no page).
     *
     * @param array<string, mixed> $availability
     * @param array<string, mixed> $provenance
     */
    private static function unavailable(array $availability, array $provenance): Response
    {
        return self::answer(null, self::meta(self::fresh('2026-09-17T10:00:00Z', 'warm'), $provenance, $availability), self::WARM);
    }

    private static function notFound(string $detail): Response
    {
        return MockResponse::problem(404, 'not-found', $detail);
    }

    /** @param array<string, mixed> $meta */
    private static function answer(mixed $data, array $meta, string $cacheControl, int $cost = 1, bool $validator = true): Response
    {
        $body = ['data' => $data, 'meta' => $meta];
        $headers = ['X-RateLimit-Cost' => (string) $cost, 'Cache-Control' => $cacheControl];
        if ($validator) {
            $headers['ETag'] = 'W/"c-'.md5((string) json_encode($body)).'"';
        }

        return MockResponse::json(200, $body, $headers);
    }
}
