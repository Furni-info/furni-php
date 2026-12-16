<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use FurniClubV2\Fixtures\ComposedRoomsSample;
use PHPUnit\Framework\TestCase;

/** Saving studio rooms: off unless the operator says so, then only this site's own forms, and a short list. */
final class StudioSaveTest extends TestCase
{
    /** @var array<string, array{resource, int, string}> */
    private static array $servers = [];

    public static function tearDownAfterClass(): void
    {
        foreach (self::$servers as [$process, , $dir]) {
            if (is_resource($process)) {
                proc_terminate($process);
            }
            foreach (glob($dir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
        self::$servers = [];
    }

    /** @return array{resource, int, string} a server with its own state directory */
    private static function server(string $name, bool $save): array
    {
        if (isset(self::$servers[$name])) {
            return self::$servers[$name];
        }
        $root = dirname(__DIR__);
        $dir = sys_get_temp_dir().'/furni-club-v2-test-save-'.getmypid().'-'.bin2hex(random_bytes(4));
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $port = random_int(19000, 19800);
            $taken = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($taken !== false) {
                fclose($taken);

                continue;
            }
            $environment = ['FURNI_CLUB_CONFIG' => __DIR__.'/fixture-config.php', 'FURNI_CLUB_FEED_DIR' => $dir] + ($save ? ['FURNI_STUDIO_SAVE' => '1'] : []) + getenv();
            $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public'], [1 => ['file', sys_get_temp_dir().'/furni-club-v2-test-server.log', 'a'], 2 => ['file', sys_get_temp_dir().'/furni-club-v2-test-server.log', 'a']], $pipes, $root, $environment);
            for ($i = 0; $i < 50 && is_resource($process); $i++) {
                if (! proc_get_status($process)['running']) {
                    break;
                }
                $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
                if ($socket !== false) {
                    fclose($socket);

                    return self::$servers[$name] = [$process, $port, $dir];
                }
                usleep(100_000);
            }
        }
        self::fail('A test server did not start.');
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $form
     *
     * @return array{int, array<string, string>, string}
     */
    private static function call(int $port, string $method, string $path, array $headers = [], array $form = []): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.$value;
        }
        $content = http_build_query($form);
        if ($method === 'POST') {
            $lines[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $lines), 'content' => $content, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
        $body = (string) file_get_contents('http://127.0.0.1:'.$port.$path, false, $context);
        $raw = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
        $out = [];
        $status = 0;
        foreach (is_array($raw) ? $raw : [] as $line) {
            if (is_string($line) && preg_match('~^HTTP/\\S+ (\\d{3})~', $line, $m) === 1) {
                $status = (int) $m[1];
            } elseif (is_string($line) && str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $out[strtolower($k)] = trim($v);
            }
        }

        return [$status, $out, $body];
    }

    /** @return array{string, string} the page's token (also its cookie) and its body */
    private static function token(int $port): array
    {
        [, $headers, $body] = self::call($port, 'GET', '/studio-room.php');
        preg_match('~name="token" value="([0-9a-f]{32})"~', $body, $m);
        self::assertNotEmpty($m, 'the page carries a token when saving is on');
        self::assertStringContainsString('studio_csrf='.$m[1], $headers['set-cookie'] ?? '');
        self::assertStringContainsString('SameSite=Strict', $headers['set-cookie'] ?? '');
        self::assertStringContainsString('HttpOnly', $headers['set-cookie'] ?? '');

        return [$m[1], $body];
    }

    /** @return array<string, string> */
    private static function own(int $port, string $token): array
    {
        return ['Origin' => 'http://127.0.0.1:'.$port, 'Cookie' => 'studio_csrf='.$token];
    }

    public function test_saving_is_off_unless_the_operator_turns_it_on(): void
    {
        [, $port] = self::server('off', false);

        [$status, $headers, $page] = self::call($port, 'GET', '/studio-room.php');
        self::assertSame(200, $status);
        self::assertStringContainsString('Saving is off on this site.', html_entity_decode(strip_tags($page)));
        self::assertStringContainsString('FURNI_STUDIO_SAVE=1', $page);
        self::assertArrayNotHasKey('set-cookie', $headers, 'no cookie when nothing can be saved');
        self::assertStringNotContainsString('Save this room', $page);

        foreach (['/studio-room-save.php', '/studio-room-delete.php'] as $path) {
            [$status] = self::call($port, 'POST', $path, ['Origin' => 'http://127.0.0.1:'.$port], ['token' => 'x']);
            self::assertSame(404, $status, $path);
        }
    }

    public function test_a_save_needs_this_sites_own_form_and_its_token(): void
    {
        [, $port] = self::server('refusals', true);
        [$token] = self::token($port);
        $form = ['token' => $token, 'preset' => 'lounge'];

        self::assertSame(405, self::call($port, 'GET', '/studio-room-save.php')[0]);
        self::assertSame(403, self::call($port, 'POST', '/studio-room-save.php', ['Cookie' => 'studio_csrf='.$token], $form)[0], 'no Origin and no Referer');
        self::assertSame(403, self::call($port, 'POST', '/studio-room-save.php', ['Origin' => 'https://evil.example', 'Cookie' => 'studio_csrf='.$token], $form)[0], 'another site');
        self::assertSame(403, self::call($port, 'POST', '/studio-room-save.php', ['Origin' => 'http://127.0.0.1:1', 'Cookie' => 'studio_csrf='.$token], $form)[0], 'another port is another origin');
        self::assertSame(403, self::call($port, 'POST', '/studio-room-save.php', self::own($port, $token), ['token' => 'ffffffffffffffffffffffffffffffff'] + $form)[0], 'a token that is not the cookie’s');
        self::assertSame(403, self::call($port, 'POST', '/studio-room-save.php', ['Origin' => 'http://127.0.0.1:'.$port], $form)[0], 'no cookie');
        [, , $page] = self::call($port, 'GET', '/studio-room.php');
        self::assertStringContainsString('Nothing stored yet.', $page, 'none of the refused posts stored anything');
    }

    public function test_save_list_and_delete_a_room_with_a_short_list(): void
    {
        [, $port] = self::server('on', true);
        [$token] = self::token($port);
        $own = self::own($port, $token);

        [$status, $headers] = self::call($port, 'POST', '/studio-room-save.php', $own, ['token' => $token, 'preset' => 'lounge']);
        self::assertSame(303, $status);
        self::assertStringContainsString('notice=saved', $headers['location'] ?? '');
        [, $headers] = self::call($port, 'POST', '/studio-room-save.php', $own, ['token' => $token, 'preset' => 'lounge']);
        self::assertStringContainsString('notice=again', $headers['location'] ?? '', 'the same spec is stored once');

        [, , $page] = self::call($port, 'GET', '/studio-room.php?notice=saved');
        self::assertStringContainsString('Saved. This room is now stored under this app', $page);
        self::assertSame(1, substr_count($page, 'action="/studio-room-delete.php"'));
        preg_match('~<code>([0-9A-Z]{26})</code>~', $page, $m);
        self::assertNotEmpty($m);
        self::assertStringContainsString('/render-sample.php/render/room/'.$m[1].'.webp', $page);

        [, $headers] = self::call($port, 'POST', '/studio-room-save.php', $own, ['token' => $token, 'plan' => 'q!']);
        self::assertStringContainsString('notice=refused', $headers['location'] ?? '', 'a spec the form refuses is never sent');

        // The demo keeps at most 8: seven more distinct rooms fill it, the next is refused before any cost.
        for ($i = 0; $i < 7; $i++) {
            self::call($port, 'POST', '/studio-room-save.php', $own, ['token' => $token, 'preset' => 'empty', 'items' => 'throne 1 1 '.$i]);
        }
        [, $headers] = self::call($port, 'POST', '/studio-room-save.php', $own, ['token' => $token, 'preset' => 'empty', 'items' => 'throne 2 2 7']);
        self::assertStringContainsString('notice=full', $headers['location'] ?? '');

        [, $headers] = self::call($port, 'POST', '/studio-room-delete.php', $own, ['token' => $token, 'id' => $m[1]]);
        self::assertStringContainsString('notice=deleted', $headers['location'] ?? '');
        [, $headers] = self::call($port, 'POST', '/studio-room-delete.php', $own, ['token' => $token, 'id' => $m[1]]);
        self::assertStringContainsString('notice=missing', $headers['location'] ?? '', 'gone already');
        [, $headers] = self::call($port, 'POST', '/studio-room-delete.php', $own, ['token' => $token, 'id' => '../../etc']);
        self::assertStringContainsString('notice=missing', $headers['location'] ?? '', 'an id that is not an id is never sent');
    }

    public function test_the_save_logic_says_a_full_quota_and_a_read_only_key(): void
    {
        $quota = Furni::client('sk_test', transport: new MockTransport(static fn(Request $r): Response => $r->method === 'POST' ? MockResponse::problem(429, 'quota-exceeded', 'full') : (new ComposedRoomsSample(sys_get_temp_dir().'/furni-club-none-'.getmypid().'.json'))->send($r, '/rooms/composed')));
        $room = studio_room([]);
        self::assertNotNull($room['spec']);
        self::assertSame('quota', studio_save_room($quota, $room['spec'], 'x'));

        $readOnly = Furni::client('pk_test', transport: new MockTransport(static fn(Request $r): Response => $r->method === 'POST' ? MockResponse::problem(403, 'secret-key-required', 'no') : (new ComposedRoomsSample(sys_get_temp_dir().'/furni-club-none-'.getmypid().'.json'))->send($r, '/rooms/composed')));
        self::assertSame('key', studio_save_room($readOnly, $room['spec'], 'x'));
        foreach (['saved', 'again', 'deleted', 'full', 'refused', 'quota', 'key', 'missing', 'error'] as $slug) {
            self::assertNotNull(studio_notice($slug), $slug);
        }
        self::assertNull(studio_notice('<script>'), 'only known slugs ever become words');
    }

    public function test_the_refusal_rules_in_one_place(): void
    {
        $server = ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'site.test:8090', 'HTTP_ORIGIN' => 'http://site.test:8090'];
        $post = ['token' => 'abc123'];
        $cookie = ['studio_csrf' => 'abc123'];

        self::assertNull(studio_post_refusal(true, $server, $post, $cookie));
        self::assertSame('off', studio_post_refusal(false, $server, $post, $cookie));
        self::assertSame('method', studio_post_refusal(true, ['REQUEST_METHOD' => 'GET'] + $server, $post, $cookie));
        self::assertSame('origin', studio_post_refusal(true, ['HTTP_ORIGIN' => 'http://site.test:9999'] + $server, $post, $cookie));
        self::assertSame('origin', studio_post_refusal(true, ['HTTP_ORIGIN' => 'http://site.test'] + $server, $post, $cookie));
        self::assertNull(studio_post_refusal(true, ['HTTP_ORIGIN' => '', 'HTTP_REFERER' => 'http://site.test:8090/studio-room.php'] + $server, $post, $cookie), 'a Referer stands in for a missing Origin');
        self::assertSame('token', studio_post_refusal(true, $server, ['token' => 'other'], $cookie));
        self::assertSame('token', studio_post_refusal(true, $server, [], $cookie));
        self::assertSame('token', studio_post_refusal(true, $server, $post, []));
    }
}
