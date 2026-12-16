<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Furni;
use Furni\Testing\MockTransport;
use Furni\Testing\RenderFixtures;
use PHPUnit\Framework\TestCase;

/** The image proxy's disk cache: a picture seen lately costs the API nothing. */
final class RenderProxyCacheTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/furni-club-render-cache-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    /** @return array{Client, MockTransport} */
    private static function client(): array
    {
        $transport = new MockTransport(RenderFixtures::answer(...));

        return [Furni::client('sk_never_sent', transport: $transport), $transport];
    }

    public function test_a_picture_is_fetched_once_and_then_answered_from_disk(): void
    {
        [$client, $transport] = self::client();

        $first = render_proxy_cached($client, '/render/furni/rare_dragonlamp.png?dir=2', null, $this->dir);
        $again = render_proxy_cached($client, '/render/furni/rare_dragonlamp.png?dir=2', null, $this->dir);

        self::assertSame(200, $first['status']);
        self::assertSame($first['body'], $again['body']);
        self::assertSame($first['headers']['Content-Type'], $again['headers']['Content-Type']);
        self::assertSame(1, $transport->sentCount(), 'the second one never left the process');
    }

    public function test_the_key_of_the_cache_is_the_allow_listed_address(): void
    {
        [$client, $transport] = self::client();

        render_proxy_cached($client, '/render/furni/rare_dragonlamp.png?dir=2', null, $this->dir);
        render_proxy_cached($client, '/render/furni/rare_dragonlamp.png?dir=2&evil=1', null, $this->dir);
        self::assertSame(1, $transport->sentCount(), 'an option nobody asks for neither reaches the API nor makes a new entry');

        render_proxy_cached($client, '/render/furni/rare_dragonlamp.png?dir=4', null, $this->dir);
        self::assertSame(2, $transport->sentCount(), 'another direction is another picture');
    }

    public function test_a_matching_etag_is_a_304_without_a_request_and_a_stale_entry_is_fetched_again(): void
    {
        [$client, $transport] = self::client();
        render_proxy_cached($client, '/render/furni/rare_dragonlamp.png', null, $this->dir);

        $same = render_proxy_cached($client, '/render/furni/rare_dragonlamp.png', RenderFixtures::ETAG, $this->dir);
        self::assertSame(304, $same['status']);
        self::assertSame('', $same['body']);
        self::assertSame(1, $transport->sentCount());

        $stale = render_proxy_cached($client, '/render/furni/rare_dragonlamp.png', null, $this->dir, ttl: 0);
        self::assertSame(200, $stale['status']);
        self::assertSame(2, $transport->sentCount(), 'past its time a picture is asked for again');
    }

    public function test_an_error_is_never_kept_and_a_path_that_is_not_an_image_is_still_refused(): void
    {
        [$client, $transport] = self::client();

        self::assertSame(404, render_proxy_cached($client, '/render/furni/nosuchfurni.png', null, $this->dir)['status']);
        self::assertSame(404, render_proxy_cached($client, '/render/furni/nosuchfurni.png', null, $this->dir)['status']);
        self::assertSame(2, $transport->sentCount(), 'a 404 is asked again, not remembered');
        self::assertSame([], glob($this->dir.'/*.bin') ?: []);

        foreach (['/furni/throne/visual', '/render/../meta/quota', 'https://evil.example/render/furni/x.png'] as $bad) {
            self::assertSame(400, render_proxy_cached($client, $bad, null, $this->dir)['status'], $bad);
        }
        self::assertSame(2, $transport->sentCount(), 'nothing was sent for those');
    }

    public function test_the_cache_stays_under_its_size_and_drops_the_oldest_first(): void
    {
        [$client] = self::client();
        mkdir($this->dir);
        foreach (['old', 'new'] as $i => $name) {
            file_put_contents($this->dir.'/'.$name.'.bin', str_repeat('x', 1000));
            file_put_contents($this->dir.'/'.$name.'.json', '{}');
            touch($this->dir.'/'.$name.'.bin', 1_700_000_000 + $i * 100);
        }

        render_proxy_cache_trim($this->dir, 1500);

        self::assertFileDoesNotExist($this->dir.'/old.bin');
        self::assertFileDoesNotExist($this->dir.'/old.json');
        self::assertFileExists($this->dir.'/new.bin');
        self::assertNotNull($client);
    }
}
