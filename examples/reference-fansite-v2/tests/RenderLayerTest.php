<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Furni;
use Furni\Testing\MockTransport;
use Furni\Testing\RenderFixtures;
use PHPUnit\Framework\TestCase;

/** The picture URLs: SDK-built, still webp, no key and no Habbo name in any of them. */
final class RenderLayerTest extends TestCase
{
    public function test_a_furni_picture_url_per_source(): void
    {
        self::assertSame('https://api.furni.info/v1/render/furni/throne.webp', furni_image_url('render', 'https://api.furni.info/v1', 'throne'));
        self::assertSame('https://api.furni.info/v1/render/furni/throne@2x.webp', furni_image_url('render', 'https://api.furni.info/v1', 'throne', 2));
        self::assertSame('/render-proxy.php/render/furni/throne.webp', furni_image_url('render', '/render-proxy.php', 'throne'), 'a proxy base is only a different base');
        self::assertSame('https://api.furni.info/v0/render/furni/throne@2x.png', furni_image_url('furni-v0', 'ignored', 'throne', 2), 'the interim renderer is unchanged');
        self::assertNull(furni_image_url('off', 'https://api.furni.info/v1', 'throne'));
    }

    public function test_an_animation_is_never_the_default(): void
    {
        // the default webp is a still; the URL builders add an animation format only when asked for.
        self::assertStringEndsWith('.webp', (string) furni_image_url('render', 'https://api.furni.info/v1', 'throne'));
        self::assertStringEndsWith('.webp?headonly=1', (string) avatar_image_url('render', 'https://api.furni.info/v1', 'hr-100-61.hd-180-1'));
    }

    public function test_an_avatar_comes_from_the_figure_only_and_only_for_the_render_source(): void
    {
        $url = avatar_image_url('render', 'https://api.furni.info/v1', 'hr-100-61.hd-180-1', 2);
        self::assertSame('https://api.furni.info/v1/render/avatar/hr-100-61.hd-180-1@2x.webp?headonly=1', $url);
        self::assertNull(avatar_image_url('furni-v0', 'x', 'hr-100-61.hd-180-1'), 'the interim renderer draws no avatars');
        self::assertNull(avatar_image_url('off', 'x', 'hr-100-61.hd-180-1'));
        self::assertNull(avatar_image_url('render', 'x', ''), 'no figure, no picture: the initials disc stays');
    }

    public function test_the_image_source_setting(): void
    {
        self::assertSame('furni-v0', site_config_from([], [])['image_source'], 'the default until /v1 renders are live');
        self::assertSame('render', site_config_from(['images' => 'render'], [])['image_source']);
        self::assertSame('off', site_config_from(['images' => 'off'], [])['image_source']);
        self::assertSame('off', site_config_from(['images' => 'banana'], [])['image_source'], 'anything else is off, never a guess');
        self::assertFalse(site_config_from(['images' => 'off'], [])['images']);

        self::assertSame('/render-sample.php', site_config_from([], [])['render_base'], 'sample mode draws from its own route');
        $live = ['mode' => 'live', 'api' => ['key' => 'k', 'base_url' => 'https://api.example/v1']];
        self::assertSame('https://api.example/v1', site_config_from($live, [])['render_base'], 'production: straight at the API');
        self::assertSame('/render-proxy.php', site_config_from($live + ['render_proxy' => true], [])['render_base'], 'the proxy is opt-in');
    }

    /** @return array{Client, MockTransport} */
    private static function proxyClient(): array
    {
        $transport = new MockTransport(RenderFixtures::answer(...));

        return [Furni::client('sk_never_sent', transport: $transport), $transport];
    }

    public function test_the_proxy_fetches_an_image_route_keyless_and_passes_the_image_on(): void
    {
        [$client, $transport] = self::proxyClient();

        $answer = render_proxy_answer($client, '/render/furni/rare_dragonlamp.png?dir=2');

        self::assertSame(200, $answer['status']);
        self::assertSame('image/png', $answer['headers']['Content-Type']);
        self::assertSame(RenderFixtures::ETAG, $answer['headers']['ETag']);
        self::assertSame('nosniff', $answer['headers']['X-Content-Type-Options']);
        self::assertSame(RenderFixtures::bytes('png'), $answer['body']);
        $sent = $transport->lastRequest();
        self::assertNotNull($sent);
        self::assertSame('GET', $sent->method);
        self::assertStringContainsString('/render/furni/rare_dragonlamp.png?dir=2', $sent->url);
        self::assertNull($sent->headers->get('Authorization'), 'a render is keyless: the key is never sent');
        self::assertStringNotContainsString('sk_never_sent', $sent->url);
    }

    public function test_the_proxy_is_not_an_open_proxy(): void
    {
        foreach (['/furni/throne/visual', '/render/../meta/quota', '//evil.example/render/furni/x.png', 'https://evil.example/render/furni/x.png', '/render/furni/a%2Fb.png', '/hotels/nl/users/x', '', '/render/furni/throne.png#x'] as $bad) {
            [$client, $transport] = self::proxyClient();
            $answer = render_proxy_answer($client, $bad);
            self::assertSame(400, $answer['status'], $bad);
            self::assertSame('invalid-path', $answer['headers']['X-Error'], $bad);
            self::assertNull($transport->lastRequest(), $bad.': nothing is sent for a path that is not an image route');
        }
    }

    public function test_the_proxy_keeps_the_servers_errors_and_revalidates(): void
    {
        [$client] = self::proxyClient();

        $missing = render_proxy_answer($client, '/render/furni/nosuchfurni.png');
        self::assertSame(404, $missing['status']);
        self::assertSame('unknown-furni', $missing['headers']['X-Error']);
        self::assertStringContainsString('width="1" height="1"', $missing['body'], 'an error is the 1x1 pixel, as on the render routes');

        self::assertSame(429, render_proxy_answer($client, '/render/furni/ratelimited.png')['status']);

        $same = render_proxy_answer($client, '/render/furni/rare_dragonlamp.png', RenderFixtures::ETAG);
        self::assertSame(304, $same['status']);
        self::assertSame('', $same['body']);
    }

    public function test_the_proxy_exists_only_in_live_mode_and_only_when_asked_for(): void
    {
        $live = ['mode' => 'live', 'api' => ['key' => 'k', 'base_url' => 'https://api.example/v1']];
        self::assertFalse(site_config_from($live, [])['render_proxy']);
        self::assertTrue(site_config_from($live + ['render_proxy' => true], [])['render_proxy']);
        self::assertFalse(site_config_from(['render_proxy' => true], [])['render_proxy'], 'sample mode has its own sample renderer');
    }
}
