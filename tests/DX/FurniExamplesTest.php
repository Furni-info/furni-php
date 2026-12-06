<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Client;
use Furni\Testing\MockResponse;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\FurniServer;

/**
 * The copyable plain-PHP furni examples (examples/*.php) run against the fixtures, as a fansite's
 * test would: what they render, and how many requests they make.
 */
final class FurniExamplesTest extends FansiteTestCase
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

    public function test_search_page(): void
    {
        $html = $this->render('search-page.php', ['q' => 'angel']);

        self::assertStringContainsString('<a href="detail-page.php?classname=xmas_c20_angel">Christmas Angel</a>', $html);
        self::assertStringContainsString('matched “Angel Wings” · 1 revision(s), 0 redrawn', $html);
        self::assertSame(3, $this->transport->sentCount(), 'the search, then one history per match');

        self::assertStringContainsString('Type at least two characters', $this->render('search-page.php', ['q' => 'a']));
        self::assertSame(0, $this->transport->sentCount(), 'too short: no request');
    }

    public function test_the_search_page_escapes_what_the_api_returns(): void
    {
        $hit = Fixtures::arrayAt(Fixtures::data('furni.search@hotel=com&q=angel'), '0');
        $server = (new FurniServer())->on('/furni/search', MockResponse::envelope([[...$hit, 'name' => '<script>alert(1)</script>', 'matched_name' => '"quoted"']]));

        $html = $this->render('search-page.php', ['q' => '<b>angel</b>'], $server);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<b>angel', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('&quot;quoted&quot;', $html);
    }

    public function test_catalogue_grid_and_its_next_link(): void
    {
        $html = $this->render('catalogue-grid.php', ['line' => 'rare']);

        self::assertStringContainsString('Troon <small>2001 · 3 rev.</small>', $html);
        self::assertStringContainsString('<p>5 items in total</p>', $html);
        self::assertStringContainsString('<a href="?line=rare&amp;cursor=Y3Vyc29yMg">Next</a>', $html);
        self::assertSame(4, $this->transport->sentCount(), 'one page + three histories');

        $next = $this->render('catalogue-grid.php', ['line' => 'rare', 'cursor' => 'Y3Vyc29yMg']);
        self::assertStringContainsString('Bijenkorflamp', $next);
        self::assertStringContainsString('<small>? · 1 rev.</small>', $next, 'an unknown release year');
        self::assertStringNotContainsString('Next', $next);
    }

    public function test_detail_page(): void
    {
        $html = $this->render('detail-page.php', ['classname' => 'throne']);

        self::assertStringContainsString('<h1>Troon <code>throne</code></h1>', $html);
        self::assertStringContainsString('<dt>Directions</dt><dd>2, 4</dd>', $html);
        self::assertStringContainsString('<tr><td>COM</td><td>Throne</td><td>#2050</td></tr>', $html);
        self::assertStringContainsString('<li>r61856, Redrawn, between 2018-11-05 and 2019-04-02</li>', $html);
        self::assertStringContainsString('<li>r30010, baseline, between unknown and 2012-12-01</li>', $html);
        self::assertStringContainsString('Not in any bundle.', $html);
        self::assertStringContainsString('<li>Kerstboom <small>seen 2026-09-13</small></li>', $html);
        self::assertSame(7, $this->transport->sentCount(), 'the item, its five relations, and the independent sidebar');
    }

    public function test_detail_page_of_a_missing_item(): void
    {
        $html = $this->render('detail-page.php', ['classname' => 'thorne']);

        self::assertStringContainsString('No such furni.', $html);
        self::assertSame(2, $this->transport->sentCount(), 'one 404 and the sidebar; no relation request');
    }
}
