<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Enums\SearchKind;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\SearchFixtures;
use PHPUnit\Framework\TestCase;

/** The home search's own helpers, with the SDK's real query path over SearchFixtures. */
final class HomeSearchTest extends TestCase
{
    public function test_a_kind_with_more_hits_than_shown_links_to_its_own_search(): void
    {
        $client = Furni::client('test-key', transport: SearchFixtures::transport());
        $search = $client->hotel(Hotel::NL)->search('ana')->take(1)->get();
        ob_start();
        home_search_sections($search, 'ana', Hotel::NL);
        $html = (string) ob_get_clean();
        self::assertStringContainsString('See all habbos →', $html);
        self::assertStringContainsString('href="/search.php?hotel=nl&amp;in=habbos&amp;q=ana"', $html);
        self::assertStringContainsString('href="/badges.php?hotel=nl&amp;q=ana"', $html);
    }

    public function test_a_text_is_checked_against_the_contract_bounds(): void
    {
        self::assertNotNull(home_search_problem('a'));
        self::assertNotNull(home_search_problem(' a '));
        self::assertNull(home_search_problem('ab'));
        self::assertNull(home_search_problem(str_repeat('x', 80)));
        self::assertNotNull(home_search_problem(str_repeat('x', 81)));
    }

    public function test_no_example_chip_is_a_real_players_name(): void
    {
        self::assertSame(['Sprite', 'Synty', 'Airathias', 'throne', 'login'], home_search_examples());
        self::assertCount(5, SearchKind::cases());
    }
}
