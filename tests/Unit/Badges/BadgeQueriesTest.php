<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Badges;

use Furni\BadgeOwnerSort;
use Furni\BadgeSort;
use Furni\Client;
use Furni\Enums\BadgeImageFormat;
use Furni\Enums\RarityTier;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelBadgeSort;
use Furni\Testing\MockTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The badge queries, answered by the schema 07 examples: badges.index (global and on a hotel),
 * badges.show, badges.owners.
 */
final class BadgeQueriesTest extends TestCase
{
    private MockTransport $transport;

    private function client(): Client
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');

        return Furni::client('k', transport: $this->transport);
    }

    private function last(): string
    {
        return rawurldecode((string) $this->transport->lastRequest()?->url);
    }

    public function test_the_global_list_sends_no_hotel_and_the_hotel_list_has_the_facet(): void
    {
        $client = $this->client();

        $client->badges()->filter(q: 'login', achievement: true)->sortBy(BadgeSort::Name)->page();
        self::assertSame('badges.index', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/badges?achievement=true&q=login&sort=name', $this->last(), 'no hotel: no facet, no count sorts');

        $page = $client->hotel(Hotel::NL)->badges()->filter(rarity: RarityTier::Common)->sortBy(HotelBadgeSort::OfficialOwners)->changedSince(new \DateTimeImmutable('2026-09-01T02:00:00.7+02:00'))->page();
        self::assertStringEndsWith('/badges?changed_since=2026-09-01T00:00:00Z&hotel=nl&rarity=common&sort=official_owners', $this->last(), 'floored, UTC');
        $login = $page->first();
        self::assertSame(['ACH_Login1', 1893211, RarityTier::Common, 41022, BadgeImageFormat::Gif], [$login?->code, $login?->facet?->officialOwnerCount, $login?->facet?->rarityTier, $login?->facet?->observed->ownerCount, $login?->image?->format]);
        self::assertSame([13842, 'eyJjIjoiQUNIX0xvZ2luMSJ9', 'enriched_users'], [$page->total, $page->nextCursor, $page->meta()->population?->scope]);
        self::assertCount(9, $login->hotels ?? []);
    }

    public function test_one_badge_and_its_owner_sample(): void
    {
        $client = $this->client();
        $nl = $client->hotel(Hotel::NL);

        $badge = $nl->badges()->get('TBU01');
        self::assertSame('badges.show', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/badges/TBU01?hotel=nl', $this->last());
        self::assertSame(['Beierse Kerstbundel', null, 412, 9, false], [$badge->summary->name, $badge->summary->achievement, $badge->summary->facet?->officialOwnerCount, $badge->summary->facet?->observed->ownerCount, (new \ReflectionClass($badge))->hasProperty('groups')]);
        self::assertSame(2592000, $badge->summary->facet?->freshness->cadenceSeconds, 'the official count has its own clock');
        self::assertNull($client->badges()->find('NO_SUCH_BADGE'));

        $owners = $nl->badges()->item('ACH_Login1')->owners()->sortBy(BadgeOwnerSort::Random)->take(50)->list();
        self::assertSame('badges.owners', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/badges/ACH_Login1/owners?hotel=nl&limit=50&sort=random', $this->last());
        $owner = $owners->first();
        self::assertSame(['Example-Ana', null], [$owner?->user->name, $owner?->timing->earliest], 'already held at the first collection: nothing is known about when it was earned');
        self::assertSame(['sampled', 1, 9], [$owners->meta()->population?->scope, $owners->meta()->population?->size, $owners->meta()->population?->of]);
    }

    public function test_the_owner_sample_is_bounded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->client()->hotel(Hotel::NL)->badges()->item('ACH_Login1')->owners()->take(51);
    }
}
