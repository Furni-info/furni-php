<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Client;
use Furni\Testing\MockResponse;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\FurniServer;

/**
 * The crafting-table and bundle examples (examples/*.php) run against the fixtures: what they
 * render, how honestly, and how many requests they make.
 */
final class CatalogueExamplesTest extends FansiteTestCase
{
    /** @param array<string, string> $get */
    private function render(string $example, array $get, ?FurniServer $server = null): string
    {
        $client = $this->fansiteWith($server ?? new FurniServer());
        $_GET = $get;
        ob_start();
        try {
            (static function (Client $client) use ($example): void {
                require __DIR__.'/../../examples/'.$example;
            })($client);
        } finally {
            $_GET = [];
        }

        return (string) ob_get_clean();
    }

    public function test_crafting_table_page(): void
    {
        $html = $this->render('crafting-table.php', ['table' => 'bazaar_c17_colourbucket']);

        self::assertStringContainsString('<h1>Verfemmer</h1>', $html);
        self::assertStringContainsString('<li>1× Blauw Bazaar Gordijn ← 1× Bazaar Gordijn + 1× Blauwe verf — costs 15c</li>', $html);
        self::assertStringContainsString('— costs at least 12c</li>', $html, 'an incomplete valuation is a lower bound');
        self::assertStringContainsString('<li>2× Bazaar Kussens ← 3× Stof — costs 6c</li>', $html, 'output and ingredient quantities');
        self::assertStringContainsString('<li>Werkbank (not read yet)</li>', $html);
        self::assertSame(3, $this->transport->sentCount(), 'two table pages and the independent sidebar');
    }

    public function test_an_unread_table_says_not_read_yet(): void
    {
        $html = $this->render('crafting-table.php', ['table' => 'crafting_table_wood'], (new FurniServer())->on(
            '/recipes/tables/crafting_table_wood',
            MockResponse::envelope(Fixtures::data('recipes.tables.crafting_table_wood@limit=200'), MockResponse::meta(['availability' => ['state' => 'known_empty', 'reason' => 'recipes-not-read'], 'page' => ['count' => 0, 'limit' => 200, 'next_cursor' => null]])),
        ));

        self::assertStringContainsString('have not been read yet', $html);
        self::assertStringNotContainsString('recipe(s)', $html);
    }

    public function test_bundle_page(): void
    {
        $html = $this->render('bundle-page.php', ['code' => 'rotating_roomdeal10']);

        self::assertStringContainsString('<p>3 different item(s), 7 in all, 1 only available in bundles</p>', $html);
        self::assertStringContainsString('Value on NL: at least 60c (2 of 3 items priced)', $html);
        self::assertStringContainsString('Carnavalstrom</a> ×2 (bundle only)</li>', $html, 'no price shown for an unpriced item');
        self::assertStringContainsString('first seen by 2014-02-24', $html);
        self::assertStringContainsString('Price (NL shop): 320 credits + 20 diamonds. Absent from the last observed NL catalogue.', $html);
        self::assertSame(1, $this->transport->sentCount(), 'items are never fetched one by one');
    }

    public function test_bundle_page_escapes_and_handles_a_missing_bundle(): void
    {
        $data = Fixtures::with(Fixtures::with(Fixtures::data('bundles.rotating_roomdeal10@hotel=nl'), 'name', '<img src=x onerror=alert(1)>'), 'in_shop', true);
        $html = $this->render('bundle-page.php', ['code' => 'x'], (new FurniServer())->on('/bundles/x', MockResponse::envelope($data, MockResponse::meta(['hotel' => 'nl']))));
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        self::assertStringContainsString('Present in the last observed NL catalogue.', $html, 'an observation, not "in the shop now"');
        self::assertStringNotContainsString('shop now', $html);

        self::assertStringContainsString('No such bundle.', $this->render('bundle-page.php', ['code' => 'no_such_bundle']));
    }
}
