<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use PHPUnit\Framework\TestCase;

/** Credentials stay server-side and hidden; live mode never degrades to sample data. */
final class ConfigTest extends TestCase
{
    public function test_without_configuration_the_site_uses_labelled_sample_data(): void
    {
        $config = site_config_from([], []);

        self::assertSame('fixture', $config['mode']);
        self::assertSame([], $config['problems']);
    }

    public function test_live_mode_without_a_key_is_a_problem_not_a_fallback(): void
    {
        $config = site_config_from(['mode' => 'live'], []);
        self::assertSame('live', $config['mode']);
        self::assertNotSame([], $config['problems']);

        $unknown = site_config_from(['mode' => 'demo'], []);
        self::assertSame('live', $unknown['mode'], 'an unknown mode must not quietly become fixture mode');
    }

    public function test_credentials_come_from_config_then_environment_then_the_env_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "# local\nFURNI_API_KEY=\"from-file\"\nexport FURNI_API_BASE_URL=https://api.example.test/v1 # comment\nFURNI_API_HEADERS='{\"CF-Access-Client-Id\":\"id\",\"CF-Access-Client-Secret\":\"secret\"}'\n");
        $api = ['env_file' => $file];

        $fromFile = site_config_from(['mode' => 'live', 'api' => $api], []);
        self::assertSame('from-file', $fromFile['key']);
        self::assertSame('https://api.example.test/v1', $fromFile['base_url']);
        self::assertSame(['CF-Access-Client-Id' => 'id', 'CF-Access-Client-Secret' => 'secret'], $fromFile['headers']);
        self::assertSame([], $fromFile['problems']);

        self::assertSame('from-env', site_config_from(['mode' => 'live', 'api' => $api], ['FURNI_API_KEY' => 'from-env'])['key']);
        self::assertSame('explicit', site_config_from(['mode' => 'live', 'api' => $api + ['key' => 'explicit']], ['FURNI_API_KEY' => 'from-env'])['key']);
        unlink($file);
    }

    public function test_problems_never_quote_a_secret(): void
    {
        $config = site_config_from(['mode' => 'live', 'api' => ['key' => 'very-secret', 'base_url' => 'http://plain.test']], ['FURNI_API_HEADERS' => 'not json very-secret-header']);

        self::assertContains('The API base URL must use https.', $config['problems']);
        self::assertStringNotContainsString('very-secret', implode(' ', $config['problems']));
    }

    public function test_the_feed_token_comes_only_from_the_environment_or_the_env_file(): void
    {
        $token = 'ft_0123456789ABCDEFGHJKMNPQRS';

        self::assertNull(site_config_from(['mode' => 'live', 'api' => ['key' => 'k']], [])['feed_token']);
        self::assertSame($token, site_config_from(['mode' => 'live', 'api' => ['key' => 'k']], ['FURNI_FEED_TOKEN' => $token])['feed_token']);
        // A token typed into the config file is never read: it would end up in a file someone could commit.
        self::assertNull(site_config_from(['mode' => 'live', 'api' => ['key' => 'k', 'feed_token' => $token]], [])['feed_token']);
        self::assertNull(site_config_from(['mode' => 'live', 'feed_token' => $token, 'api' => ['key' => 'k']], [])['feed_token']);

        $file = tempnam(sys_get_temp_dir(), 'furni-club-env');
        self::assertIsString($file);
        file_put_contents($file, "FURNI_FEED_TOKEN={$token}\n");
        self::assertSame($token, site_config_from(['mode' => 'live', 'api' => ['key' => 'k', 'env_file' => $file]], [])['feed_token']);
        unlink($file);
    }

    public function test_only_a_publishable_key_may_go_into_a_page(): void
    {
        self::assertSame(['state' => 'ok', 'key' => 'pk_demo123'], embed_key_decision('pk_demo123'));
        self::assertSame(['state' => 'none', 'key' => null], embed_key_decision(null));
        self::assertSame(['state' => 'none', 'key' => null], embed_key_decision(''));
        // A secret key, a feed token, a legacy bare key and junk are refused, and never handed back.
        foreach (['sk_demo123', 'ft_0123456789ABCDEFGHJKMNPQRS', 'bare0123456789', 'PK_demo', ' pk_demo'] as $notPublishable) {
            self::assertSame(['state' => 'not-publishable', 'key' => null], embed_key_decision($notPublishable), $notPublishable);
        }
    }

    public function test_the_publishable_key_comes_only_from_the_environment_or_the_env_file(): void
    {
        self::assertNull(site_config_from(['mode' => 'live', 'api' => ['key' => 'k']], [])['publishable_key']);
        self::assertSame('pk_demo', site_config_from(['mode' => 'live', 'api' => ['key' => 'k']], ['FURNI_PUBLISHABLE_KEY' => 'pk_demo'])['publishable_key']);
        self::assertNull(site_config_from(['mode' => 'live', 'publishable_key' => 'pk_demo', 'api' => ['key' => 'k', 'publishable_key' => 'pk_demo']], [])['publishable_key']);
    }

    public function test_the_scrape_guard_is_on_in_live_mode_and_off_in_preview_unless_asked(): void
    {
        self::assertTrue(site_config_from(['mode' => 'live'], [])['guard']['enabled']);
        self::assertFalse(site_config_from([], [])['guard']['enabled']);
        self::assertTrue(site_config_from(['guard' => ['enabled' => true]], [])['guard']['enabled']);
        self::assertFalse(site_config_from(['mode' => 'live', 'guard' => ['enabled' => false]], [])['guard']['enabled']);
        self::assertNull(site_config_from(['guard' => ['proxy_header' => 'bad header!']], [])['guard']['proxy_header']);
        self::assertSame('X-Forwarded-For', site_config_from(['guard' => ['proxy_header' => 'X-Forwarded-For']], [])['guard']['proxy_header']);
    }
}
