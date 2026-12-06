<?php

declare(strict_types=1);

namespace FurniClub\Tests;

use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** What the catalogue page asks the API for, and how it handles cursors and empty results. */
final class CataloguePageTest extends TestCase
{
    public function test_filters_hotel_sort_and_cursor_reach_the_api_and_the_category_list_is_fetched_alongside(): void
    {
        $site = new LiveSite(self::api(next: 'c2'), hotel: 'nl');

        $response = $site->get('/furni?hotel=de&q=throne&category=chair&type=floor&kind=rare&sort=name&cursor=abc123');

        self::assertSame(200, $response->status);
        $sent = $site->sent();
        self::assertCount(2, $sent, 'one page and one category list, nothing per card');
        $page = self::only($sent, '/furni');
        self::assertSame(['category' => 'chair', 'cursor' => 'abc123', 'hotel' => 'de', 'limit' => '24', 'q' => 'throne', 'rare' => 'true', 'sort' => 'name', 'type' => 'floor'], self::sorted($page['query']));
        self::assertSame(['hotel' => 'de'], self::only($sent, '/furni/categories')['query']);
    }

    public function test_unknown_filter_values_are_dropped_rather_than_sent(): void
    {
        $site = new LiveSite(self::api());

        $site->get('/furni?hotel=nl&type=ceiling&kind=cheap&sort=random&category=../etc');

        self::assertSame(['hotel' => 'nl', 'limit' => '24', 'sort' => '-release'], self::sorted(self::only($site->sent(), '/furni')['query']));
    }

    public function test_the_next_link_carries_the_cursor_and_hotel_and_the_hotel_switcher_drops_the_cursor(): void
    {
        $site = new LiveSite(self::api(next: 'NEXT-CURSOR'));

        $html = $site->get('/furni?hotel=com&kind=rare&cursor=first-cursor')->body;

        self::assertStringContainsString('href="/furni?hotel=com&amp;kind=rare&amp;cursor=NEXT-CURSOR"', $html);
        self::assertStringContainsString('href="/furni?hotel=com&amp;kind=rare">← First page', $html);
        // The hotel form resubmits the filters, never the cursor (it belongs to the old hotel's query).
        self::assertStringContainsString('<input type="hidden" name="kind" value="rare">', $html);
        self::assertStringNotContainsString('name="cursor"', $html);
    }

    public function test_a_rejected_cursor_starts_again_from_the_first_page(): void
    {
        $site = new LiveSite(static fn(Request $r): Response => isset(MockTransport::queryOf($r)['cursor'])
            ? MockResponse::problem(400, 'invalid-cursor', 'Cursor from another query.')
            : self::api()($r));

        $response = $site->get('/furni?hotel=nl&cursor=stale');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('That page link had expired', $response->body);
        $pages = array_values(array_filter($site->sent(), static fn(array $s): bool => $s['path'] === '/furni'));
        self::assertCount(2, $pages);
        self::assertArrayNotHasKey('cursor', $pages[1]['query']);
    }

    public function test_an_empty_name_filter_falls_back_to_a_ranked_search_afterwards(): void
    {
        $site = new LiveSite(self::api(rows: []));

        $html = $site->get('/furni?hotel=nl&q=troon')->body;

        $paths = array_column($site->sent(), 'path');
        self::assertSame('/furni/search', end($paths), 'the search depends on the empty answer, so it comes last');
        self::assertStringContainsString('No furni match that on Habbo.nl', $html);
        self::assertStringContainsString('Closest names, on any hotel', $html);
    }

    public function test_a_failing_category_list_does_not_take_the_catalogue_down(): void
    {
        $site = new LiveSite(static fn(Request $r): Response => str_ends_with((string) parse_url($r->url, PHP_URL_PATH), '/categories')
            ? MockResponse::problem(503, 'temporarily-unavailable')
            : self::api()($r));

        $response = $site->get('/furni?hotel=nl');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Troon', $response->body);
        self::assertStringContainsString('The category list couldn’t load', $response->body);
    }

    /**
     * A small stand-in for the catalogue endpoints.
     *
     * @param list<array<string, mixed>>|null $rows
     *
     * @return \Closure(Request): Response
     */
    public static function api(?string $next = null, ?array $rows = null): \Closure
    {
        return static function (Request $r) use ($next, $rows): Response {
            $path = (string) parse_url($r->url, PHP_URL_PATH);
            $hotel = MockTransport::queryOf($r)['hotel'] ?? 'nl';
            $meta = MockResponse::meta(['hotel' => $hotel]);

            return match (true) {
                str_ends_with($path, '/furni/categories') => MockResponse::envelope([['category' => 'chair', 'item_count' => 3]], $meta),
                str_ends_with($path, '/furni/search') => MockResponse::envelope([self::row('throne', 'Troon') + ['score' => 0.9, 'matched_name' => 'Troon']], $meta),
                str_ends_with($path, '/furni') => MockResponse::envelope($rows ?? [self::row('throne', 'Troon')], $meta + ['page' => ['count' => count($rows ?? [1]), 'limit' => 24, 'next_cursor' => $next, 'total' => 40]]),
                default => MockResponse::problem(404, 'not-found'),
            };
        };
    }

    /** @return array<string, mixed> */
    public static function row(string $classname, string $name): array
    {
        return ['classname' => $classname, 'name' => $name, 'name_hotel' => 'nl', 'type' => 'floor', 'category' => 'chair', 'line' => 'rare',
            'capabilities' => ['tradeable' => true, 'rare' => true, 'ltd' => false, 'nft' => false, 'is_clothing' => false], 'release_year' => 2001];
    }

    /**
     * @param list<array{path: string, query: array<string, string>}> $sent
     *
     * @return array{path: string, query: array<string, string>}
     */
    private static function only(array $sent, string $path): array
    {
        $matches = array_values(array_filter($sent, static fn(array $s): bool => $s['path'] === $path));
        self::assertCount(1, $matches, "exactly one request to $path");

        return $matches[0];
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<string, string>
     */
    private static function sorted(array $query): array
    {
        ksort($query);

        return $query;
    }
}
