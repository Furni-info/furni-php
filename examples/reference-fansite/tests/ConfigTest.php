<?php

declare(strict_types=1);

namespace FurniClub\Tests;

use Furni\Hotel;
use FurniClub\ClientFactory;
use FurniClub\Config;
use FurniClub\EnvFile;
use FurniClub\Links;
use FurniClub\NotConfigured;
use FurniClub\Request;
use PHPUnit\Framework\TestCase;

/** Configuration: credentials stay server-side and hidden, live mode never degrades to fixtures. */
final class ConfigTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/furni-club-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter(glob($this->dir.'/{,.}*', GLOB_BRACE) ?: [], 'is_file'));
        rmdir($this->dir);
    }

    public function test_without_configuration_the_site_runs_on_labelled_fixtures(): void
    {
        $config = Config::fromArray($this->dir, []);

        self::assertTrue($config->isFixture());
        self::assertSame([], $config->problems);
    }

    public function test_live_mode_without_a_key_refuses_to_start_instead_of_using_fixtures(): void
    {
        $config = Config::fromArray($this->dir, ['mode' => 'live']);

        self::assertFalse($config->isFixture());
        $this->expectException(NotConfigured::class);
        ClientFactory::create($config);
    }

    public function test_an_unknown_mode_is_a_problem_not_a_silent_fallback(): void
    {
        $config = Config::fromArray($this->dir, ['mode' => 'demo']);

        self::assertFalse($config->isFixture());
        self::assertNotSame([], $config->problems);
    }

    public function test_credentials_come_from_config_then_environment_then_env_file(): void
    {
        file_put_contents($this->dir.'/.env', implode("\n", [
            '# local only',
            'FURNI_API_KEY="key-from-file"',
            'FURNI_API_BASE_URL=https://api.example.test/v1 # inline comment',
            "FURNI_API_HEADERS='{\"CF-Access-Client-Id\":\"id-from-file\",\"CF-Access-Client-Secret\":\"secret-from-file\"}'",
        ]));
        $api = ['env_file' => $this->dir.'/.env'];

        $fromFile = Config::fromArray($this->dir, ['mode' => 'live', 'api' => $api]);
        self::assertSame('key-from-file', $fromFile->apiKey());
        self::assertSame('https://api.example.test/v1', $fromFile->baseUrl);
        self::assertSame(['CF-Access-Client-Id' => 'id-from-file', 'CF-Access-Client-Secret' => 'secret-from-file'], $fromFile->headers());

        $fromEnvironment = Config::fromArray($this->dir, ['mode' => 'live', 'api' => $api], ['FURNI_API_KEY' => 'key-from-env']);
        self::assertSame('key-from-env', $fromEnvironment->apiKey());

        $explicit = Config::fromArray($this->dir, ['mode' => 'live', 'api' => $api + ['key' => 'key-from-config']], ['FURNI_API_KEY' => 'key-from-env']);
        self::assertSame('key-from-config', $explicit->apiKey());
    }

    public function test_credentials_never_appear_in_debug_output_or_problem_messages(): void
    {
        $config = Config::fromArray($this->dir, ['mode' => 'live', 'api' => ['key' => 'very-secret-key', 'base_url' => 'http://insecure.test']], ['FURNI_API_HEADERS' => '{not json: very-secret-header}']);

        $shown = print_r($config, true).var_export($config->__debugInfo(), true).implode(' ', $config->problems);
        self::assertStringNotContainsString('very-secret', $shown);
        self::assertStringContainsString('[redacted]', $shown);
        self::assertContains('The API base URL must use https.', $config->problems);
    }

    public function test_env_file_values_are_parsed_without_touching_the_process_environment(): void
    {
        file_put_contents($this->dir.'/.env', "export A=plain\nB='single # not a comment'\nC=\"double\\ttab\"\nnot a line\n");

        self::assertSame(['A' => 'plain', 'B' => 'single # not a comment', 'C' => "double\ttab"], EnvFile::read($this->dir.'/.env'));
        self::assertFalse(getenv('A'));
        self::assertSame([], EnvFile::read($this->dir.'/missing.env'));
    }

    public function test_links_always_carry_the_hotel_and_changing_anything_drops_the_cursor(): void
    {
        $links = new Links(Hotel::DE, Request::to('/furni?hotel=de&q=thron&cursor=abc&sort=name'));

        self::assertSame('/furni/rare_dragonlamp%2A4?hotel=de', $links->furni('rare_dragonlamp*4'));
        self::assertSame('/bundles?hotel=de&shop=yes', $links->to('/bundles', ['shop' => 'yes', 'exclusive' => null]));
        self::assertSame('/furni?hotel=de&q=thron&sort=-release', $links->current(['sort' => '-release']));
        self::assertSame('/furni?hotel=de&q=thron&cursor=abc&sort=name', $links->current([], keepCursor: true));
        self::assertSame(['path' => '/furni', 'query' => ['q' => 'thron', 'sort' => 'name']], $links->hotelSwitch());
    }
}
