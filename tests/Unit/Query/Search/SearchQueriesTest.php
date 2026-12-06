<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Search;

use Furni\Enums\Emptiness;
use Furni\Enums\GroupType;
use Furni\Enums\MatchedOn;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Testing\MockTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The searches through their public entry points, answered by the schema 02 and 03 examples:
 * users.search, groups.search, rooms.search.
 */
final class SearchQueriesTest extends TestCase
{
    private MockTransport $transport;

    /** Records the real request, and answers from the fixture for its `q` alone (filters and limits vary). */
    private function nl(): \Furni\HotelContext
    {
        $fixtures = MockTransport::fixtures(__DIR__.'/../../../Fixtures');
        $this->transport = new MockTransport(static function (Request $request) use ($fixtures): \Furni\Http\Response {
            [$path] = explode('?', $request->url, 2);

            return $fixtures->send(new Request('GET', $path.'?q='.rawurlencode((string) (MockTransport::queryOf($request)['q'] ?? ''))));
        });

        return Furni::client('k', transport: $this->transport)->hotel(Hotel::NL);
    }

    private function lastUrl(): string
    {
        return rawurldecode((string) $this->transport->lastRequest()?->url);
    }

    public function test_users_in_the_servers_order_with_former_names(): void
    {
        $nl = $this->nl();
        $hits = $nl->users()->search('pixel')->list();

        self::assertSame('users.search', $this->transport->lastRequest()?->operation);
        self::assertSame(['Example-Ana', 'Example-Anna'], $hits->map(static fn($h): string => $h->user->name), 'the server\'s ranking, kept');
        $former = $hits->toArray()[1];
        self::assertSame([MatchedOn::FormerName, 'Example-Anah', 0.71], [$former->matchedOn, $former->matchedName, $former->score]);
        self::assertSame('public_profiles', $hits->meta()->population?->scope);

        $nl->users()->search('pixel')->filter(formerNames: false)->take(25)->list();
        self::assertStringContainsString('users/search?former_names=false&limit=25&q=pixel', $this->lastUrl());
    }

    public function test_groups_and_rooms(): void
    {
        $nl = $this->nl();

        $group = $nl->groups()->search('guild')->list()->first();
        self::assertSame('groups.search', $this->transport->lastRequest()?->operation);
        self::assertSame(['Example Guild', GroupType::Closed, 'closed'], [$group?->group->name, $group?->group->groupType(), $group?->group->type]);
        $nl->groups()->search('guild')->filter(type: GroupType::Exclusive)->first();
        self::assertStringContainsString('groups/search?limit=1&q=guild&type=exclusive', $this->lastUrl());

        $room = $nl->rooms()->search('museum')->list()->first();
        self::assertSame('rooms.search', $this->transport->lastRequest()?->operation);
        self::assertSame(['Example Showroom', 12345678], [$room?->room->name, $room?->room->numericId]);
        self::assertSame(Emptiness::KnownEmpty, $nl->rooms()->search('zzzz')->list()->emptiness(), 'no match is data');
    }

    public function test_take_is_bounded_to_the_contract_cap(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->nl()->users()->search('pixel')->take(26);
    }

    public function test_an_unknown_group_type_is_kept(): void
    {
        $summary = $this->nl()->groups()->search('guild')->list()->first()?->group;
        self::assertNotNull($summary);
        $raw = $summary->raw();
        $raw['type'] = 'secret';

        self::assertSame(GroupType::Unrecognized, \Furni\Data\Groups\GroupSummary::fromReader(\Furni\Hydration\Reader::of($raw))->groupType());
    }
}
