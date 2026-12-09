<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/**
 * Every name, motto and description the API sends is text a stranger chose, and this site shows it
 * on a public page. The site runs against a sample API whose text fields all carry markup
 * (FURNI_CLUB_FIXTURE_HOSTILE): a quote and a tag that close what they sit in, a script, an ampersand.
 * Starting from the pages that show Habbos, groups, rooms and furni, the test follows every link to
 * another page of the site and checks that none of them lets the markup through unescaped.
 */
final class HostileDataTest extends TestCase
{
    /** @var resource|null */
    private static $server;

    private static int $port = 0;

    /** Pages that show a Habbo, a group, a room, a badge or furni by name, to start the crawl from. */
    private const SEEDS = [
        '/', '/furni.php?hotel=nl', '/item.php?hotel=nl&cn=throne', '/item-market.php?hotel=nl&cn=throne', '/bundles.php?hotel=nl', '/bundle.php?hotel=nl&code=sample_picnic_room',
        '/crafting.php?hotel=nl', '/recipes.php?hotel=nl', '/search.php?hotel=nl&q=tallow', '/search.php?hotel=nl&in=groups&q=guild',
        '/habbo.php?hotel=nl&id=hhnl-9f1c2a7e', '/habbo-badges.php?hotel=nl&id=hhnl-9f1c2a7e', '/habbo-friends.php?hotel=nl&id=hhnl-9f1c2a7e', '/habbo-groups.php?hotel=nl&id=hhnl-9f1c2a7e',
        '/habbo-rooms.php?hotel=nl&id=hhnl-9f1c2a7e', '/habbo-history.php?hotel=nl&id=hhnl-9f1c2a7e', '/habbo-sessions.php?hotel=nl&id=hhnl-9f1c2a7e',
        '/group.php?hotel=nl&id=g-hhnl-4f26b1c0', '/room.php?hotel=nl&id=r-hhnl-88aa3d21', '/badges.php?hotel=nl', '/badge.php?hotel=nl&code=ACH_Login1',
        '/leaderboards.php?hotel=nl', '/leaderboards.php?hotel=nl&board=largest-groups', '/leaderboards.php?hotel=nl&board=rarest-badges', '/activity.php?hotel=nl',
        '/market.php?hotel=nl', '/market-log.php?hotel=nl', '/live-market.php?hotel=nl', '/shop.php?hotel=nl', '/shop-offers.php?hotel=nl', '/hotels.php?hotel=nl', '/hotel.php?hotel=nl',
        '/clothing-popular.php?hotel=nl', '/movers.php?hotel=nl', '/deals.php?hotel=nl', '/ltd.php?hotel=nl', '/book.php?hotel=nl', '/studio.php',
    ];

    private const MAX_PAGES = 150;

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__);
        $state = sys_get_temp_dir().'/furni-club-v2-hostile-'.getmypid();
        for ($attempt = 0; $attempt < 5 && self::$server === null; $attempt++) {
            $port = random_int(19100, 19999);
            $taken = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($taken !== false) {
                fclose($taken);

                continue;
            }
            $environment = ['FURNI_CLUB_CONFIG' => __DIR__.'/fixture-config.php', 'FURNI_CLUB_FIXTURE_HOSTILE' => '1', 'FURNI_CLUB_FEED_DIR' => $state, 'FURNI_CLUB_ERASURE_DIR' => $state.'-erasures'] + getenv();
            $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public'], [1 => ['file', sys_get_temp_dir().'/furni-club-v2-hostile-server.log', 'a'], 2 => ['file', sys_get_temp_dir().'/furni-club-v2-hostile-server.log', 'a']], $pipes, $root, $environment);
            for ($i = 0; $i < 50 && is_resource($process); $i++) {
                if (! proc_get_status($process)['running']) {
                    break;
                }
                $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
                if ($socket !== false) {
                    fclose($socket);
                    self::$server = $process;
                    self::$port = $port;
                    break;
                }
                usleep(100_000);
            }
        }
        self::assertNotNull(self::$server, 'The test server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
        }
    }

    public function test_the_pages_that_show_a_habbo_a_group_or_a_room_escape_what_the_api_sent(): void
    {
        $escaped = htmlspecialchars(FixtureApi::HOSTILE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        foreach (['/habbo.php?hotel=nl&id=hhnl-9f1c2a7e', '/group.php?hotel=nl&id=g-hhnl-4f26b1c0', '/room.php?hotel=nl&id=r-hhnl-88aa3d21', '/search.php?hotel=nl&q=tallow', '/habbo-groups.php?hotel=nl&id=hhnl-9f1c2a7e', '/habbo-rooms.php?hotel=nl&id=hhnl-9f1c2a7e'] as $path) {
            [$status, , $body] = $this->get($path);
            self::assertSame(200, $status, $path);
            self::assertStringContainsString($escaped, $body, "{$path} shows the text, escaped");
            self::assertStringNotContainsString('<script>alert(1)', $body, "{$path} lets markup through");
        }
    }

    public function test_no_page_the_site_links_to_lets_a_name_motto_or_description_through_as_markup(): void
    {
        $queue = self::SEEDS;
        $seen = [];
        $shown = 0;
        while ($queue !== [] && count($seen) < self::MAX_PAGES) {
            $path = array_shift($queue);
            $key = (string) preg_replace('~[?&]cursor=[^&]*~', '', $path);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            [$status, $headers, $body] = $this->get($path);
            self::assertContains($status, [200, 301, 302, 303, 400, 404, 422, 503], "{$path} answered {$status}");
            if (! str_contains($headers['content-type'] ?? '', 'text/html')) {
                continue;
            }
            ++$shown;
            self::assertStringNotContainsString('<script>alert(1)', $body, "{$path} lets a hostile name through as markup");
            self::assertStringNotContainsString('"><script', $body, "{$path} lets a hostile name close an attribute");
            self::assertDoesNotMatchRegularExpression('~<script[^>]*>[^<]*alert\(1\)~', $body, "{$path}");
            if (preg_match_all('~href="(/[a-z0-9-]+\.php[^"#]*)"~', $body, $links) > 0) {
                foreach ($links[1] as $href) {
                    $next = html_entity_decode($href, ENT_QUOTES);
                    if (! isset($seen[$next]) && ! str_starts_with($next, '/studio-room-') && ! str_starts_with($next, '/erasure')) {
                        $queue[] = $next;
                    }
                }
            }
        }
        self::assertGreaterThan(60, $shown, 'the crawl reached a good part of the site');
    }

    public function test_the_json_routes_say_they_are_json(): void
    {
        [$status, $headers, $body] = $this->get('/suggest.php?hotel=nl&q=thr');
        self::assertSame(200, $status);
        self::assertStringContainsString('application/json', $headers['content-type'] ?? '');
        self::assertIsArray(json_decode($body, true), 'the markup is data in JSON, which the script shows as text');
    }

    /** @return array{int, array<string, string>, string} */
    private function get(string $path): array
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
        $body = (string) file_get_contents('http://127.0.0.1:'.self::$port.$path, false, $context);
        $headers = [];
        $status = 0;
        $lines = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
        foreach (is_array($lines) ? $lines : [] as $line) {
            if (! is_string($line)) {
                continue;
            }
            if (preg_match('~^HTTP/\S+ (\d{3})~', $line, $m)) {
                $status = (int) $m[1];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        return [$status, $headers, $body];
    }
}
