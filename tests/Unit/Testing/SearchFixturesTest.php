<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Enums\Emptiness;
use Furni\Enums\SearchKind;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelContext;
use Furni\Testing\SearchFixtures;
use PHPUnit\Framework\TestCase;

/** The consumer-facing search fixtures, read back through the SDK's real query path. */
final class SearchFixturesTest extends TestCase
{
    private function nl(): HotelContext
    {
        return Furni::client('k', transport: SearchFixtures::transport())->hotel(Hotel::NL);
    }

    public function test_an_ordinary_search_fills_every_kind_and_honours_types_and_take(): void
    {
        $all = $this->nl()->search('ana')->get();
        self::assertSame([], $all->unavailable());
        self::assertSame(SearchKind::cases(), $all->requested);
        self::assertSame(['Example-Ana', 'Example-Anna'], array_map(static fn($h): string => $h->user->name, $all->users->items ?? []));

        $two = $this->nl()->search('ana')->types(SearchKind::Badges, SearchKind::Users)->take(1)->get();
        self::assertNull($two->rooms, 'not requested');
        self::assertSame([], $two->unavailable(), 'not requested is not failed');
        self::assertSame([1, true], [count($two->users->items ?? []), $two->users->hasMore ?? null]);
        self::assertSame([1, true], [count($two->badges->items ?? []), $two->badges->hasMore ?? null]);
    }

    public function test_the_failure_and_empty_cases(): void
    {
        $partial = $this->nl()->search(SearchFixtures::ONE_KIND_TIMES_OUT)->get();
        self::assertSame([SearchKind::Rooms], $partial->unavailable());
        self::assertNotNull($partial->users);

        $none = $this->nl()->search(SearchFixtures::NO_MATCH)->get();
        self::assertSame([[], false], [$none->groups?->items, $none->groups?->hasMore], 'a kind that answered with nothing is a section, not null');
        self::assertSame([], $none->unavailable());

        try {
            $this->nl()->search(SearchFixtures::ALL_KINDS_FAIL)->get();
            self::fail('every kind failing is a 503');
        } catch (TemporarilyUnavailableException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(InvalidParameterException::class);
        $this->nl()->search('a')->get();
    }

    public function test_badges_and_similar_items(): void
    {
        $badges = $this->nl()->badges()->search('login')->take(2)->list();
        self::assertSame(['ACH_Login1', 'ACH_Login2'], $badges->map(static fn($b): string => $b->code));
        self::assertSame(Emptiness::KnownEmpty, $this->nl()->badges()->search(SearchFixtures::NO_MATCH)->list()->emptiness());

        $similar = $this->nl()->furni()->item('throne')->similar()->list();
        self::assertSame([135, null], array_map(static fn($s): ?int => $s->price?->currentPrice, $similar->toArray()));
        $bare = Furni::client('k', transport: SearchFixtures::transport())->furni()->item('throne')->similar()->list();
        self::assertSame([null, null], array_map(static fn($s) => $s->price, $bare->toArray()), 'no hotel: no price');
        self::assertSame(Emptiness::KnownEmpty, $this->nl()->furni()->item(SearchFixtures::LONELY)->similar()->list()->emptiness());

        $this->expectException(NotFoundException::class);
        $this->nl()->furni()->item(SearchFixtures::UNKNOWN)->similar()->list();
    }
}
