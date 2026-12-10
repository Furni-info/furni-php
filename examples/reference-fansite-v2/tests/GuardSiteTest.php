<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The scrape guard on a running site (sample data, no network): a visitor over a limit is refused
 * before anything is asked of the API, and so is everyone once the day's budget is gone.
 */
final class GuardSiteTest extends TestCase
{
    /** @var list<array{process: resource, dir: string}> */
    private array $servers = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server['process']);
            foreach (glob($server['dir'].'/*') ?: [] as $file) {
                @unlink($file);
            }
            foreach (glob($server['dir'].'-*/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($server['dir']);
        }
        $this->servers = [];
    }

    /**
     * @param array<string, int|float> $limits
     * @return array{port: int, log: string}
     */
    private function site(array $limits): array
    {
        $root = dirname(__DIR__);
        $dir = sys_get_temp_dir().'/furni-club-guard-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $log = $dir.'/dispatches.log';
        touch($log);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $port = random_int(19000, 19900);
            if (@fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1) !== false) {
                continue;
            }
            $environment = ['FURNI_CLUB_CONFIG' => __DIR__.'/guard-config.php', 'FURNI_CLUB_FIXTURE_LOG' => $log, 'FURNI_CLUB_FEED_DIR' => $dir.'-feed', 'FURNI_CLUB_ERASURE_DIR' => $dir.'-erasures', 'FURNI_CLUB_GUARD_DIR' => $dir.'/guard', 'FURNI_CLUB_GUARD_LIMITS' => json_encode($limits)] + getenv();
            $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public'], [1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $pipes, $root, $environment);
            for ($i = 0; $i < 50 && is_resource($process); $i++) {
                if (! proc_get_status($process)['running']) {
                    break;
                }
                $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
                if ($socket !== false) {
                    fclose($socket);
                    $this->servers[] = ['process' => $process, 'dir' => $dir];

                    return ['port' => $port, 'log' => $log];
                }
                usleep(100_000);
            }
        }
        self::fail('The test server did not start.');
    }

    /** @return array{int, array<string, string>, string} */
    private function get(int $port, string $path): array
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
        $body = (string) file_get_contents('http://127.0.0.1:'.$port.$path, false, $context);
        $headers = [];
        $status = 0;
        $lines = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
        foreach (is_array($lines) ? $lines : [] as $line) {
            if (is_string($line) && preg_match('~^HTTP/\S+ (\d{3})~', $line, $m)) {
                $status = (int) $m[1];
            } elseif (is_string($line) && str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        return [$status, $headers, $body];
    }

    /** @return array<string, mixed> */
    private static function json(string $body): array
    {
        $decoded = json_decode($body, true);
        self::assertIsArray($decoded);
        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function dispatches(string $log): int
    {
        return count(file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
    }

    public function test_a_visitor_over_the_request_limit_gets_429_and_the_api_is_not_called(): void
    {
        $site = $this->site(['page_capacity' => 3, 'page_refill' => 0.0001]);
        for ($i = 0; $i < 3; $i++) {
            self::assertSame(200, $this->get($site['port'], '/item.php?cn=throne')[0]);
        }
        $before = $this->dispatches($site['log']);
        self::assertGreaterThan(0, $before);

        [$status, $headers, $body] = $this->get($site['port'], '/item.php?cn=throne');

        self::assertSame(429, $status);
        self::assertGreaterThan(0, (int) ($headers['retry-after'] ?? 0));
        self::assertStringContainsString('Slow down a little', $body);
        self::assertSame($before, $this->dispatches($site['log']), 'a refused request asks the API for nothing');

        [$json, $jsonHeaders, $jsonBody] = $this->get($site['port'], '/suggest.php?q=thr');
        self::assertSame(429, $json, 'JSON routes share the limit');
        self::assertStringContainsString('application/json', $jsonHeaders['content-type'] ?? '');
        self::assertSame('rate-limited', self::json($jsonBody)['error'] ?? null);
        self::assertSame($before, $this->dispatches($site['log']));
    }

    public function test_paging_deeper_has_its_own_tighter_limit(): void
    {
        $site = $this->site(['deep_capacity' => 2, 'deep_refill' => 0.0001]);
        // A made-up cursor is answered with a redirect to the list's start: it was admitted, not refused.
        self::assertNotSame(429, $this->get($site['port'], '/furni.php?cursor=abc')[0]);
        self::assertNotSame(429, $this->get($site['port'], '/furni.php?cursor=abd')[0]);
        $before = $this->dispatches($site['log']);

        self::assertSame(429, $this->get($site['port'], '/furni.php?cursor=abe')[0]);
        self::assertSame(200, $this->get($site['port'], '/furni.php')[0], 'the first page of a list is not paging deeper');
        self::assertGreaterThan($before, $this->dispatches($site['log']));
    }

    public function test_a_visitor_over_the_api_call_limit_is_refused_before_the_call(): void
    {
        $site = $this->site(['spend_capacity' => 4, 'spend_refill' => 0.0001, 'request_cap' => 50]);
        $statuses = [];
        for ($i = 0; $i < 8; $i++) {
            $statuses[] = $this->get($site['port'], '/item.php?cn=throne')[0];
        }
        self::assertContains(429, $statuses);
        self::assertLessThanOrEqual(4, $this->dispatches($site['log']), 'no more calls than the visitor had tokens for');
    }

    public function test_when_the_daily_budget_is_gone_the_api_is_not_called_and_the_page_says_busy(): void
    {
        $site = $this->site(['daily_budget' => 4, 'request_cap' => 50]);
        $statuses = [];
        for ($i = 0; $i < 8; $i++) {
            $statuses[] = $this->get($site['port'], '/item.php?cn=throne');
        }
        $busy = array_values(array_filter($statuses, static fn(array $r): bool => $r[0] === 503));
        self::assertNotEmpty($busy, 'the budget ran out');
        self::assertStringContainsString('busy right now', $busy[0][2]);
        self::assertGreaterThan(0, (int) ($busy[0][1]['retry-after'] ?? 0));
        $spent = $this->dispatches($site['log']);
        self::assertLessThanOrEqual(4, $spent, 'never more calls than the day’s budget');

        $this->get($site['port'], '/furni.php');
        $this->get($site['port'], '/suggest.php?q=thr');
        self::assertSame($spent, $this->dispatches($site['log']), 'nothing new is asked once the budget is gone');
        [$json, , $jsonBody] = $this->get($site['port'], '/suggest.php?q=thr');
        self::assertSame(503, $json);
        self::assertSame('busy', self::json($jsonBody)['error'] ?? null);
    }

    public function test_one_request_cannot_make_more_calls_than_the_cap(): void
    {
        $site = $this->site(['request_cap' => 1]);
        [$status] = $this->get($site['port'], '/item.php?cn=throne');   // an item page needs several calls
        self::assertSame(429, $status);
        self::assertLessThanOrEqual(1, $this->dispatches($site['log']));
    }

    public function test_the_live_update_routes_refuse_a_stale_watermark_and_unlisted_names(): void
    {
        $site = $this->site([]);
        [$old, , $body] = $this->get($site['port'], '/market-delta.php?since=2020-01-01T00:00:00Z&cn=throne');
        self::assertSame(400, $old);
        self::assertSame('bad-watermark', self::json($body)['error'] ?? null);
        self::assertSame(0, $this->dispatches($site['log']), 'a backlog walk is never started');

        $now = gmdate('Y-m-d\TH:i:s\Z', time() - 30);
        self::assertSame(400, $this->get($site['port'], '/market-delta.php?since='.$now.'&cn=../etc')[0]);
        self::assertSame(400, $this->get($site['port'], '/market-log-delta.php?since=2020-01-01T00:00:00Z')[0]);
    }

    public function test_the_json_routes_answer_only_the_fields_their_page_uses(): void
    {
        $site = $this->site([]);
        [$status, , $body] = $this->get($site['port'], '/suggest.php?q=thr');
        self::assertSame(200, $status);
        $answer = self::json($body);
        self::assertSame(['hotel', 'query', 'suggestions'], $this->sorted($answer));
        $suggestions = $answer['suggestions'] ?? [];
        self::assertIsArray($suggestions);
        foreach ($suggestions as $suggestion) {
            self::assertIsArray($suggestion);
            self::assertSame(['category', 'classname', 'image', 'name', 'url'], $this->sorted($suggestion));
        }

        $now = gmdate('Y-m-d\TH:i:s\Z', time() - 30);
        [$delta, , $deltaBody] = $this->get($site['port'], '/market-delta.php?since='.$now.'&cn=throne');
        self::assertSame(200, $delta);
        $answer = self::json($deltaBody);
        self::assertSame(['changed', 'hotel', 'notes', 'rows', 'watermark'], $this->sorted($answer));
    }

    public function test_the_second_identical_live_poll_is_answered_from_the_short_cache(): void
    {
        $site = $this->site([]);
        $now = gmdate('Y-m-d\TH:i:s\Z', time() - 30);
        $path = '/market-delta.php?since='.$now.'&cn=throne';
        self::assertSame(200, $this->get($site['port'], $path)[0]);
        $first = $this->dispatches($site['log']);
        [, $headers] = $this->get($site['port'], $path);
        self::assertSame('hit', $headers['x-demo-cache'] ?? null);
        self::assertStringContainsString('application/json', $headers['content-type'] ?? '', 'a cached answer is still JSON');
        self::assertSame('no-store', $headers['cache-control'] ?? null);
        self::assertSame($first, $this->dispatches($site['log']), 'a repeat spends nothing');

        $suggest = '/suggest.php?q=thr';
        $this->get($site['port'], $suggest);
        $spent = $this->dispatches($site['log']);
        $this->get($site['port'], $suggest);
        self::assertSame($spent, $this->dispatches($site['log']));
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<string> the data's keys, sorted
     */
    private function sorted(array $data): array
    {
        $keys = [];
        foreach (array_keys($data) as $key) {
            $keys[] = (string) $key;
        }
        sort($keys);

        return $keys;
    }
}
