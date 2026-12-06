<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Data\Rooms\RoomSearchHit;
use Furni\Data\Users\UserSearchHit;
use Furni\Enums\MatchedOn;
use Furni\Exceptions\InvalidParameterException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\EventFixtures;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/**
 * The search wording in lib/social.php against the SDK's search fixtures: no match is never "doesn't
 * exist", what was searched comes from the answer, a former-name hit says so, and the site's own q
 * bounds are the contract's.
 */
final class SearchWordingTest extends TestCase
{
    private static function client(): Client
    {
        return Furni::client('test', transport: EventFixtures::transport());
    }

    public function test_no_match_is_never_does_not_exist(): void
    {
        $nl = self::client()->hotel(Hotel::NL);
        foreach (['habbos' => $nl->users()->search('zzzz'), 'groups' => $nl->groups()->search('zzzz'), 'rooms' => $nl->rooms()->search('zzzz')] as $family => $search) {
            $notes = search_notes($search->list()->meta()->availability, $family);

            self::assertCount(1, $notes, $family);
            self::assertMatchesRegularExpression('~That isn’t every(one| group| room) on the hotel\.$~', $notes[0]['text'], $family);
            self::assertDoesNotMatchRegularExpression('~no such|doesn’t exist|does not exist|nobody~i', $notes[0]['text'], $family);
        }
    }

    public function test_what_was_searched_comes_from_the_answer(): void
    {
        $nl = self::client()->hotel(Hotel::NL);

        $scope = search_scope($nl->users()->search('tallow')->list()->meta(), 'habbos');
        self::assertStringContainsString('Searched 1,980,000 tracked players.', $scope);
        self::assertStringNotContainsString('public profiles', $scope, 'the search covers tracked players, private ones included');
        self::assertStringNotContainsString('Private profiles never appear', $scope);
        self::assertStringContainsString('renames seen since 8 Aug 2026', $scope, 'the coverage date, not typed in');
        self::assertStringContainsString('the order is Furni.info’s', $scope);
        self::assertStringContainsString('discovered groups', search_scope($nl->groups()->search('guild')->list()->meta(), 'groups'));
        self::assertStringContainsString('discovered rooms', search_scope($nl->rooms()->search('museum')->list()->meta(), 'rooms'));
    }

    public function test_a_former_name_hit_says_which_name_matched(): void
    {
        $hits = self::client()->hotel(Hotel::NL)->users()->search('tallow')->list();
        $former = array_values(array_filter($hits->toArray(), static fn(UserSearchHit $h): bool => $h->matchedOn === MatchedOn::FormerName));

        self::assertCount(1, $former);
        self::assertStringContainsString('matched a former name: “'.$former[0]->matchedName.'”', user_search_row($former[0]));
        foreach ($hits as $hit) {
            self::assertDoesNotMatchRegularExpression('~\b0\.\d+\b~', user_search_row($hit), 'no score shown: rank order only');
        }
    }

    public function test_the_sites_q_bounds_are_the_contracts(): void
    {
        self::assertNotNull(search_term_problem('a', 'habbos'));
        self::assertNull(search_term_problem('ab', 'habbos'));
        self::assertNull(search_term_problem(str_repeat('a', 30), 'habbos'));
        self::assertNotNull(search_term_problem(str_repeat('a', 31), 'habbos'));
        self::assertNull(search_term_problem(str_repeat('a', 60), 'rooms'));
        self::assertNotNull(search_term_problem(str_repeat('a', 61), 'groups'));

        // The server agrees: what the site refuses, it refuses too (and the site still handles that 400).
        try {
            self::client()->hotel(Hotel::NL)->users()->search('a')->list();
            self::fail('a one-letter search is refused');
        } catch (InvalidParameterException $e) {
            self::assertSame('q', $e->param());
        }
    }

    public function test_a_room_hit_whose_owner_is_not_shown_says_only_that(): void
    {
        // owner null means only "not shown", never "no owner" or someone unnamed.
        $body = json_decode(UserFixtures::roomSearch()->body, true);
        self::assertIsArray($body);
        $data = $body['data'] ?? null;
        self::assertIsArray($data);
        $first = $data[0] ?? null;
        self::assertIsArray($first);
        $room = $first['room'] ?? null;
        self::assertIsArray($room);
        $room['owner'] = null;
        $first['room'] = $room;
        $data[0] = $first;
        $body['data'] = $data;
        $client = Furni::client('test', transport: (new MockTransport())->push(MockResponse::json(200, $body)));

        $hits = $client->hotel(Hotel::NL)->rooms()->search('museum')->list();
        $rows = array_map(static fn(RoomSearchHit $hit): string => html_entity_decode(strip_tags(room_search_row($hit))), array_values(array_filter(iterator_to_array($hits), static fn(mixed $h): bool => $h instanceof RoomSearchHit)));

        self::assertStringContainsString('owner not shown', $rows[0]);
        self::assertStringNotContainsString('owned by', $rows[0]);
        self::assertStringNotContainsString('can no longer name', $rows[0]);
        self::assertStringContainsString('owned by', $rows[1] ?? 'owned by', 'a shown owner reads as before');
    }
}
