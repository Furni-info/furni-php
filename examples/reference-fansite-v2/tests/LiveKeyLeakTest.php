<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The key is never shown. The site runs in live mode, through its real code path (config, client, cache,
 * request log), against a stub API on this machine that wants a canary key; the canary and a canary feed
 * token are put where production puts them (the environment). Every page, header, script, style sheet and
 * picture the site sends, on good paths and on failing ones (a 401, a 500, a server that repeats the
 * credential it was sent in its error text, an API that cannot be reached), must be free of both.
 */
final class LiveKeyLeakTest extends TestCase
{
    /** The real shape of a key: `sk_` and a PASETO v4.local token (base64url, with - and _). */
    private const KEY = 'sk_v4.local.CANARY-keyDoNotShow_0123456789abcdefghijklmnop-XYZ';

    /** A second key the site was never given, which the API repeats. */
    private const OTHER_KEY = 'sk_v4.local.OTHERCANARY-QWxhZGRpbjpvcGVuIHNlc2FtZQ_0123456789abcdefgh.eyJraWQiOiJrXzIifQ';

    private const FEED_TOKEN = 'ft_CANARY0123456789ABCDEFGHJK';

    /** @var list<resource> */
    private static array $processes = [];

    /** @var list<string> */
    private static array $files = [];

    public static function tearDownAfterClass(): void
    {
        foreach (self::$processes as $process) {
            if (is_resource($process)) {
                proc_terminate($process);
            }
        }
        foreach (self::$files as $file) {
            is_dir($file) ? self::removeTree($file) : @unlink($file);
        }
    }

    private string $varDir = '';

    private static function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            is_dir($dir.'/'.$entry) ? self::removeTree($dir.'/'.$entry) : @unlink($dir.'/'.$entry);
        }
        @rmdir($dir);
    }

    public function test_live_mode_never_sends_the_key_or_the_feed_token_to_a_visitor(): void
    {
        $log = $this->tempFile('stub');
        $stub = $this->start(['STUB_KEY' => self::KEY, 'STUB_LOG' => $log, 'STUB_OTHER_KEY' => self::OTHER_KEY], dirname(__DIR__).'/tests/support', 'stub-api.php');
        $site = $this->site($stub);

        $seen = $this->crawl($site, [
            '/', '/furni.php?hotel=nl', '/item.php?hotel=nl&cn=throne', '/item-market.php?hotel=nl&cn=throne', '/bundles.php?hotel=nl', '/crafting.php?hotel=nl',
            '/search.php?hotel=nl&q=tallow', '/habbo.php?hotel=nl&id=hhnl-9f1c2a7e', '/group.php?hotel=nl&id=g-hhnl-4f26b1c0', '/room.php?hotel=nl&id=r-hhnl-88aa3d21',
            '/badges.php?hotel=nl', '/market.php?hotel=nl', '/market-log.php?hotel=nl', '/live-market.php?hotel=nl', '/shop.php?hotel=nl', '/hotels.php?hotel=nl', '/hotel.php?hotel=nl',
            '/leaderboards.php?hotel=nl', '/movers.php?hotel=nl', '/studio.php', '/about.php', '/erasure.php',
            // The picture proxy fetches with the key on the site's side and sends only the bytes on.
            '/render-proxy.php/render/furni/throne.webp', '/render-proxy.php/render/avatar/hd-180-1.png',
            '/suggest.php?hotel=nl&q=thr', '/market-delta.php?hotel=nl&since=2026-09-28T10:10:02Z&cn=throne',
            // The embed page may show a publishable key only: this is a secret one, so it must show none.
            '/embed.php',
        ]);
        self::assertGreaterThan(20, $seen['pages'], 'the crawl covered the site');

        $requests = (string) file_get_contents($log);
        self::assertStringContainsString(' keyed', $requests, 'the site did call the API with the key');
        self::assertStringNotContainsString('wrong-auth', $requests);
        self::assertStringNotContainsString(self::KEY, $requests, 'the stub never logs it either');
        self::assertSame([], $seen['leaks'], "The key or the feed token reached a visitor:\n".implode("\n", $seen['leaks']));
    }

    public function test_a_page_of_thumbnails_through_the_proxy_never_meets_the_guard_and_a_repeat_costs_nothing(): void
    {
        $log = $this->tempFile('stub');
        $stub = $this->start(['STUB_KEY' => self::KEY, 'STUB_LOG' => $log, 'STUB_OTHER_KEY' => self::OTHER_KEY], dirname(__DIR__).'/tests/support', 'stub-api.php');
        $cache = $this->tempFile('render-cache');
        // The API buckets are nearly empty: the proxy must not draw on them.
        $site = $this->site($stub, ['FURNI_CLUB_RENDER_CACHE_DIR' => $cache, 'FURNI_CLUB_GUARD_LIMITS' => (string) json_encode(['page_capacity' => 3, 'page_refill' => 0, 'spend_capacity' => 3, 'spend_refill' => 0])]);

        for ($d = 0; $d < 60; $d++) {
            [$status, , $body] = $this->get($site, '/render-proxy.php/render/furni/throne.webp?dir='.($d % 8).'&frame='.$d);
            self::assertSame(200, $status, 'picture '.$d.' of a page of thumbnails');
            self::assertNotSame('', $body);
        }
        $sent = substr_count((string) file_get_contents($log), '/render/furni/throne');
        self::assertSame(60, $sent, 'each distinct picture was fetched once');

        for ($d = 0; $d < 60; $d++) {
            [$status] = $this->get($site, '/render-proxy.php/render/furni/throne.webp?dir='.($d % 8).'&frame='.$d);
            self::assertSame(200, $status);
        }
        self::assertSame($sent, substr_count((string) file_get_contents($log), '/render/furni/throne'), 'a reload is answered from the disk cache: nothing goes to the API');

        $pages = [];
        for ($i = 0; $i < 6; $i++) {
            $pages[] = $this->get($site, '/about.php')[0];
        }
        self::assertContains(429, $pages, 'the pages are still guarded: the proxy is the only thing that has its own bucket');
        [$status] = $this->get($site, '/render-proxy.php/furni/throne/visual');
        self::assertSame(400, $status, 'still only /render/… and badge images');
    }

    public function test_the_editors_keyed_furni_route_is_held_by_the_scrape_guard(): void
    {
        $log = $this->tempFile('stub');
        $stub = $this->start(['STUB_KEY' => self::KEY, 'STUB_LOG' => $log, 'STUB_OTHER_KEY' => self::OTHER_KEY], dirname(__DIR__).'/tests/support', 'stub-api.php');
        // Pages are free here; the spend bucket holds 3 calls and never refills.
        $site = $this->site($stub, ['FURNI_CLUB_GUARD_LIMITS' => (string) json_encode(['page_capacity' => 500, 'page_refill' => 0, 'spend_capacity' => 3, 'spend_refill' => 0])]);

        $statuses = [];
        for ($i = 0; $i < 12; $i++) {
            $statuses[] = $this->get($site, '/studio-room-furni.php?cn=sample_probe_'.$i)[0];
        }
        $outbound = substr_count((string) file_get_contents($log), '/v1/furni/');
        self::assertContains(429, $statuses, 'after the budget the route answers 429');
        self::assertLessThanOrEqual(3, $outbound, 'and nothing leaves the process past it: only the budgeted calls reached the API');

        $before = substr_count((string) file_get_contents($log), '/v1/');
        for ($i = 0; $i < 5; $i++) {
            $this->get($site, '/studio-room-furni.php?cn=sample_probe_9'.$i);
        }
        self::assertSame($before, substr_count((string) file_get_contents($log), '/v1/'), 'an exhausted budget sends nothing at all');

        // The room picture is also drawn through the guarded client: it is held by the same budget.
        [$status] = $this->get($site, '/studio-room-image.php?preset=lounge');
        self::assertSame(429, $status);
        self::assertSame($before, substr_count((string) file_get_contents($log), '/v1/'));
    }

    public function test_a_production_profile_that_asks_for_the_proxy_or_the_request_log_does_not_run(): void
    {
        $log = $this->tempFile('stub');
        $stub = $this->start(['STUB_KEY' => self::KEY, 'STUB_LOG' => $log, 'STUB_OTHER_KEY' => self::OTHER_KEY], dirname(__DIR__).'/tests/support', 'stub-api.php');
        $site = $this->site($stub, ['FURNI_CLUB_CONFIG' => __DIR__.'/production-refused-config.php']);

        foreach (['/', '/furni.php?q=sofa', '/market.php'] as $path) {
            [$status, , $body] = $this->get($site, $path);
            self::assertSame(503, $status, $path);
            self::assertStringContainsString('isn’t connected to Furni.info', $body);
            self::assertStringContainsString('isn’t affiliated with or endorsed by Sulake', $body, 'the error page carries the fan-site disclaimer');
            self::assertStringNotContainsString(self::KEY, $body);
        }
        [$status] = $this->get($site, '/render-proxy.php/render/furni/throne.webp');
        self::assertNotSame(200, $status, 'the proxy is not served');
        self::assertSame('', is_file($log) ? (string) file_get_contents($log) : '', 'nothing reached the API');
    }

    public function test_every_script_and_style_sheet_is_free_of_it(): void
    {
        $stub = $this->start(['STUB_KEY' => self::KEY, 'STUB_OTHER_KEY' => self::OTHER_KEY], dirname(__DIR__).'/tests/support', 'stub-api.php');
        $site = $this->site($stub);
        $assets = array_map(static fn(string $f): string => '/assets/'.basename($f), glob(dirname(__DIR__).'/public/assets/*.{js,css,svg}', GLOB_BRACE) ?: []);
        self::assertGreaterThan(5, count($assets));
        foreach ($assets as $asset) {
            [$status, $headers, $body] = $this->get($site, $asset);
            self::assertSame(200, $status, $asset);
            self::assertSame([], $this->leaks($asset, $headers, $body), $asset);
        }
    }

    public function test_a_failing_api_never_puts_the_key_on_an_error_page(): void
    {
        $stub = $this->start(['STUB_KEY' => self::KEY, 'STUB_OTHER_KEY' => self::OTHER_KEY], dirname(__DIR__).'/tests/support', 'stub-api.php');
        $site = $this->site($stub);
        $leaks = [];
        foreach ([
            '/item.php?hotel=nl&cn=sample_boom' => [500, 502, 503],       // the API answered 500
            '/item.php?hotel=nl&cn=sample_reflect' => [401, 403, 500, 503],    // the API repeated the credential it was sent
            '/habbo.php?hotel=nl&id=sample_reflect' => [401, 403, 404, 500, 503],
            '/search.php?hotel=nl&q=sample_boom' => [200, 500, 502, 503],
        ] as $path => $statuses) {
            [$status, $headers, $body] = $this->get($site, $path);
            self::assertContains($status, $statuses, "{$path} answered {$status}");
            self::assertNotSame('', $body, $path);
            array_push($leaks, ...$this->leaks($path, $headers, $body));
        }
        self::assertSame([], $leaks, "The key reached an error page:\n".implode("\n", $leaks));

        // The wrong key: the stub refuses it with a 401, and the page says so without repeating what was sent.
        $wrong = $this->site($stub, ['FURNI_API_KEY' => 'sk_v4.local.WRONGCANARY-0000000000000000000000000000']);
        [$status, $headers, $body] = $this->get($wrong, '/item.php?hotel=nl&cn=throne');
        self::assertContains($status, [401, 403, 500, 503]);
        self::assertSame([], $this->leaks('wrong key', $headers, $body, ['sk_v4.local.WRONGCANARY-0000000000000000000000000000']));
    }

    public function test_an_api_that_cannot_be_reached_never_puts_the_key_on_the_page(): void
    {
        // Nothing listens on the discard port: the SDK raises a transport exception on every call.
        $site = $this->site('http://127.0.0.1:9/v1');
        $leaks = [];
        foreach (['/', '/item.php?hotel=nl&cn=throne', '/habbo.php?hotel=nl&id=hhnl-9f1c2a7e', '/market.php?hotel=nl', '/render-proxy.php/render/furni/throne.webp', '/embed.php'] as $path) {
            [$status, $headers, $body] = $this->get($site, $path);
            self::assertGreaterThan(0, $status, $path);
            array_push($leaks, ...$this->leaks($path, $headers, $body));
        }
        self::assertSame([], $leaks, "The key reached a page while the API was down:\n".implode("\n", $leaks));
    }

    public function test_the_request_log_is_off_unless_the_config_file_turns_it_on_and_never_holds_the_key(): void
    {
        // Off by default, and no environment variable or query string can switch it on in live mode.
        $off = site_config_from(['mode' => 'live', 'api' => ['key' => 'k']], ['FURNI_API_KEY' => 'k', 'FURNI_CLUB_DEV_REQUEST_LOG' => '1', 'FURNI_REQUEST_LOG' => '1']);
        self::assertFalse($off['request_log']);
        self::assertFalse($off['dev_timing']);
        self::assertNull($off['dispatch_cap']);
        foreach (['1', 'true', 1, 'yes'] as $loose) {
            self::assertFalse(site_config_from(['mode' => 'live', 'dev' => ['request_log' => $loose]], ['FURNI_API_KEY' => 'k'])['request_log'], 'only an explicit true counts');
        }
        self::assertTrue(site_config_from(['mode' => 'live', 'dev' => ['request_log' => true]], ['FURNI_API_KEY' => 'k'])['request_log']);

        // Switched on in the config file, with the key in play: what it writes is free of the key.
        $stub = $this->start(['STUB_KEY' => self::KEY, 'STUB_OTHER_KEY' => self::OTHER_KEY], dirname(__DIR__).'/tests/support', 'stub-api.php');
        $site = $this->site($stub, ['FURNI_TEST_REQUEST_LOG' => '1']);
        $logFile = $this->varDir.'/measure/requests.log';
        $seen = $this->crawl($site, ['/item.php?hotel=nl&cn=throne', '/item.php?hotel=nl&cn=sample_boom', '/habbo.php?hotel=nl&id=hhnl-9f1c2a7e', '/market.php?hotel=nl']);
        self::assertSame([], $seen['leaks']);
        self::assertFileExists($logFile, 'the log was written');
        $written = (string) file_get_contents($logFile);
        self::assertNotSame('', $written);
        self::assertStringNotContainsString(self::KEY, $written);
        self::assertStringNotContainsString(self::FEED_TOKEN, $written);
        self::assertStringNotContainsString('Authorization', $written);
        self::assertStringNotContainsString('Bearer', $written);
    }

    /**
     * @param list<string> $seeds
     *
     * @return array{pages: int, leaks: list<string>}
     */
    private function crawl(string $site, array $seeds): array
    {
        $queue = $seeds;
        $seen = [];
        $leaks = [];
        $pages = 0;
        while ($queue !== [] && count($seen) < 120) {
            $path = array_shift($queue);
            $key = (string) preg_replace('~[?&]cursor=[^&]*~', '', $path);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            [$status, $headers, $body] = $this->get($site, $path);
            ++$pages;
            array_push($leaks, ...$this->leaks($path.' ('.$status.')', $headers, $body));
            if (str_contains($headers['content-type'] ?? '', 'text/html') && preg_match_all('~(?:href|src)="(/[a-z0-9-]+\.php[^"#]*|/assets/[^"#]+)"~', $body, $links) > 0) {
                foreach ($links[1] as $href) {
                    $next = html_entity_decode($href, ENT_QUOTES);
                    if (! isset($seen[$next]) && ! str_starts_with($next, '/studio-room-')) {
                        $queue[] = $next;
                    }
                }
            }
        }

        return ['pages' => $pages, 'leaks' => $leaks];
    }

    /**
     * @param array<string, string> $headers
     * @param list<string>          $secrets
     *
     * @return list<string>
     */
    private function leaks(string $where, array $headers, string $body, array $secrets = [self::KEY, self::FEED_TOKEN, self::OTHER_KEY]): array
    {
        $found = [];
        $everything = ['body' => $body, 'headers' => implode("\n", array_map(static fn(string $k, string $v): string => "{$k}: {$v}", array_keys($headers), $headers))];
        foreach ($secrets as $secret) {
            // The whole value, its base64 and URL forms, and its tail: any of them is the key.
            $forms = [$secret, base64_encode($secret), rawurlencode($secret), substr($secret, -16)];
            foreach ($everything as $part => $text) {
                foreach ($forms as $form) {
                    if (str_contains($text, $form)) {
                        $found[] = "{$where}: the {$part} contains {$form}";
                    }
                }
            }
        }
        // A credential in the making: an Authorization header on a response, or "Bearer <something key-like>" in a page.
        if (isset($headers['authorization']) || isset($headers['www-authenticate']) && preg_match('/Bearer\s+\S{12,}/', $headers['www-authenticate']) === 1) {
            $found[] = "{$where}: a response header carries a credential";
        }
        if (preg_match('/Bearer\s+(?:sk|pk|ft)_[A-Za-z0-9]{8,}/', $body) === 1) {
            $found[] = "{$where}: the body shows a bearer credential";
        }

        return $found;
    }

    /**
     * The site, in live mode, against this API (a base URL ending /v1).
     *
     * @param array<string, string> $environment
     */
    private function site(string $stub, array $environment = []): string
    {
        $state = $this->tempFile('state');
        // Each site writes under its own var directory: a suite running beside this one (or a dev server in the
        // same checkout) shares no cache, log or guard file with it.
        $this->varDir = $this->tempFile('var');
        $env = $environment + ['FURNI_CLUB_VAR_DIR' => $this->varDir, 'FURNI_API_KEY' => self::KEY, 'FURNI_FEED_TOKEN' => self::FEED_TOKEN, 'FURNI_STUB_URL' => $stub, 'FURNI_CLUB_CONFIG' => __DIR__.'/live-config.php', 'FURNI_CLUB_FEED_DIR' => $state.'-feed', 'FURNI_CLUB_ERASURE_DIR' => $state.'-erasures'];

        return $this->start($env, dirname(__DIR__).'/public', null, '');
    }

    /**
     * Starts PHP's built-in server and returns its address. For the stub API the address ends in /v1.
     *
     * @param array<string, string> $environment
     */
    private function start(array $environment, string $docroot, ?string $router = null, string $suffix = '/v1'): string
    {
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $port = random_int(21000, 21999);
            $taken = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($taken !== false) {
                fclose($taken);

                continue;
            }
            $command = [PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $docroot];
            if ($router !== null) {
                $command[] = $docroot.'/'.$router;
            }
            $logFile = sys_get_temp_dir().'/furni-club-v2-live-test-server.log';
            $process = proc_open($command, [1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']], $pipes, dirname(__DIR__), $environment + getenv());
            for ($i = 0; $i < 50 && is_resource($process); $i++) {
                if (! proc_get_status($process)['running']) {
                    break;
                }
                $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
                if ($socket !== false) {
                    fclose($socket);
                    self::$processes[] = $process;

                    return 'http://127.0.0.1:'.$port.$suffix;
                }
                usleep(100_000);
            }
        }
        self::fail('A test server did not start.');
    }

    private function tempFile(string $label): string
    {
        $file = sys_get_temp_dir().'/furni-club-v2-live-'.$label.'-'.getmypid().'-'.bin2hex(random_bytes(3));
        self::$files[] = $file;

        return $file;
    }

    /** @return array{int, array<string, string>, string} */
    private function get(string $base, string $path): array
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20]]);
        $body = (string) @file_get_contents($base.$path, false, $context);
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
