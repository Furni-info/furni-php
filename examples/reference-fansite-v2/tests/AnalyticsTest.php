<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cookie-free Umami analytics: off unless the operator sets a website id (a UUID), and then one script tag
 * from this site's own origin, so the content security policy stays 'self'.
 */
final class AnalyticsTest extends TestCase
{
    private const ID = '0f3c9a52-7b1e-4d6a-9c80-2e5b41a7d3f6';

    /** @var list<resource> */
    private array $processes = [];

    protected function tearDown(): void
    {
        foreach ($this->processes as $process) {
            proc_terminate($process);
        }
        $this->processes = [];
    }

    public function test_analytics_are_off_by_default(): void
    {
        self::assertNull(site_config_from([], [])['umami_website_id']);
        $page = $this->page([]);
        self::assertStringNotContainsString('umami', $page);
        self::assertStringNotContainsString('data-website-id', $page);
    }

    public function test_a_website_id_in_the_environment_or_the_config_file_turns_the_script_on(): void
    {
        self::assertSame(self::ID, site_config_from([], ['FURNI_UMAMI_WEBSITE_ID' => self::ID])['umami_website_id']);
        self::assertSame(self::ID, site_config_from(['analytics' => ['umami_website_id' => self::ID]], [])['umami_website_id']);
        self::assertSame('0F3C9A52-7B1E-4D6A-9C80-2E5B41A7D3F6', site_config_from([], ['FURNI_UMAMI_WEBSITE_ID' => '0F3C9A52-7B1E-4D6A-9C80-2E5B41A7D3F6'])['umami_website_id']);

        $page = $this->page(['FURNI_UMAMI_WEBSITE_ID' => self::ID]);
        self::assertStringContainsString('<script defer src="/umami/script.js" data-website-id="'.self::ID.'" data-host-url="/umami" data-exclude-search="true" data-do-not-track="true"></script>', $page);
        self::assertSame(1, substr_count($page, 'data-website-id'));
    }

    public function test_the_script_never_leaves_this_origin_and_keeps_search_strings_and_do_not_track(): void
    {
        $page = $this->page(['FURNI_UMAMI_WEBSITE_ID' => self::ID]);
        self::assertSame(1, preg_match('~<script[^>]*data-website-id[^>]*>~', $page, $tag));
        self::assertStringContainsString('data-exclude-search="true"', $tag[0]);
        self::assertStringContainsString('data-do-not-track="true"', $tag[0]);
        self::assertStringNotContainsString('http', $tag[0], 'only this site\'s own /umami path');
    }

    #[DataProvider('badValues')]
    public function test_a_value_that_is_not_a_uuid_is_not_rendered(string $bad): void
    {
        self::assertNull(site_config_from([], ['FURNI_UMAMI_WEBSITE_ID' => $bad])['umami_website_id']);
        $page = $this->page(['FURNI_UMAMI_WEBSITE_ID' => $bad]);
        self::assertStringNotContainsString('data-website-id', $page);
        self::assertStringNotContainsString('umami', $page);
    }

    /** @return iterable<string, array{string}> */
    public static function badValues(): iterable
    {
        yield 'a script tag' => ['"><script>alert(1)</script>'];
        yield 'an attribute break' => [self::ID.'" onload="x'];
        yield 'not hex' => ['zzzzzzzz-7b1e-4d6a-9c80-2e5b41a7d3f6'];
        yield 'too short' => ['0f3c9a52-7b1e-4d6a-9c80'];
        yield 'a trailing newline' => [self::ID."\n"];
        yield 'plain text' => ['my-site'];
    }

    /**
     * The home page of a running site with this environment.
     *
     * @param array<string, string> $env
     */
    private function page(array $env): string
    {
        $root = dirname(__DIR__);
        $dir = sys_get_temp_dir().'/furni-club-analytics-'.bin2hex(random_bytes(4));
        mkdir($dir);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $port = random_int(19000, 19900);
            if (@fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1) !== false) {
                continue;
            }
            $environment = $env + ['FURNI_CLUB_CONFIG' => __DIR__.'/guard-config.php', 'FURNI_CLUB_VAR_DIR' => $dir, 'FURNI_CLUB_GUARD_LIMITS' => json_encode(['page_capacity' => 1000])] + getenv();
            $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public'], [1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $pipes, $root, $environment);
            for ($i = 0; $i < 50 && is_resource($process); $i++) {
                if (! proc_get_status($process)['running']) {
                    break;
                }
                $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
                if ($socket !== false) {
                    fclose($socket);
                    $this->processes[] = $process;
                    $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);

                    return (string) file_get_contents('http://127.0.0.1:'.$port.'/about.php', false, $context);
                }
                usleep(100_000);
            }
        }
        self::fail('The test server did not start.');
    }
}
