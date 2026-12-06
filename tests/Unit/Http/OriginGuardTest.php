<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Exceptions\ConfigurationException;
use Furni\Furni;
use Furni\Http\Origin;
use Furni\Http\Request;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * Credentials stay on the configured API origin (scheme, host, port): the extra headers (a
 * Cloudflare Access secret, say) and the API key never go to another host, whatever URL a request
 * was built from.
 */
final class OriginGuardTest extends TestCase
{
    private const SECRET = 'cf-access-secret-value-1234';

    private MockTransport $transport;

    private function send(string $url, bool $keyed = false): void
    {
        $this->transport = new MockTransport(static fn() => MockResponse::envelope(['ok' => true]));
        $client = Furni::client('test-key', baseUrl: 'https://api.furni.example/v1', headers: ['CF-Access-Client-Secret' => self::SECRET], transport: $this->transport);
        $client->runtime()->send(new Request('GET', $url, requiresKey: $keyed));
    }

    private function sentHeader(string $name): ?string
    {
        $sent = $this->transport->sent();
        self::assertCount(1, $sent);

        return $sent[0]->headers->get($name);
    }

    public function test_extra_headers_go_to_the_base_origin(): void
    {
        $this->send('https://api.furni.example/v1/feeds/x/head');
        self::assertSame(self::SECRET, $this->sentHeader('CF-Access-Client-Secret'));

        $this->send('https://API.furni.example:443/v1/anything');
        self::assertSame(self::SECRET, $this->sentHeader('CF-Access-Client-Secret'), 'the same origin, spelled differently');
    }

    /** @return iterable<string, array{string}> */
    public static function elsewhere(): iterable
    {
        yield 'another host' => ['https://cdn.example/v1/feeds/market_events/nl/g_aaaaaaaa/1.json'];
        yield 'a sibling subdomain' => ['https://evil.furni.example/v1/x'];
        yield 'another scheme' => ['http://api.furni.example/v1/x'];
        yield 'another port' => ['https://api.furni.example:8443/v1/x'];
        yield 'user info' => ['https://api.furni.example@attacker.example/v1/x'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('elsewhere')]
    public function test_extra_headers_never_leave_the_base_origin(string $url): void
    {
        $this->send($url);

        self::assertNull($this->sentHeader('CF-Access-Client-Secret'));
        self::assertNotNull($this->sentHeader('User-Agent'), 'the request itself still goes, without the secret');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('elsewhere')]
    public function test_the_api_key_never_leaves_the_base_origin(string $url): void
    {
        try {
            $this->send($url, keyed: true);
            self::fail('a keyed request off the API origin is refused');
        } catch (ConfigurationException $e) {
            self::assertStringNotContainsString('test-key', $e->getMessage());
        }
        self::assertCount(0, $this->transport->sent(), 'refused before any I/O');
    }

    public function test_origins(): void
    {
        self::assertSame('https://a.example:443', Origin::of('https://A.example/x?y'));
        self::assertSame('http://a.example:8080', Origin::of('http://a.example:8080/'));
        self::assertNull(Origin::of('/v1/relative'));
        self::assertNull(Origin::of('//a.example/x'));
        self::assertFalse(Origin::same('https://attacker.example', 'https://a.example'));
    }
}
