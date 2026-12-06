<?php

declare(strict_types=1);

namespace Furni\Tests\Unit;

use Furni\Config;
use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\FurniException;
use Furni\Furni;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function test_defaults(): void
    {
        $config = new Config();

        self::assertSame('https://api.furni.info/v1', $config->baseUrl);
        self::assertFalse($config->hasApiKey());
        self::assertSame([], $config->headers->names);
        self::assertNull($config->connectTimeout, 'no override: the profile decides');
        self::assertNull($config->timeout);
        self::assertSame('interactive', $config->profile->name, 'interactive is the default in every environment, CLI included');
    }

    public function test_base_url_is_normalized(): void
    {
        self::assertSame('http://127.0.0.1:8400/v1', (new Config(baseUrl: ' http://127.0.0.1:8400/v1/ '))->baseUrl);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidBaseUrls(): iterable
    {
        yield 'relative' => ['/v1'];
        yield 'no scheme' => ['api.furni.info/v1'];
        yield 'ftp' => ['ftp://api.furni.info/v1'];
        yield 'query' => ['https://api.furni.info/v1?x=1'];
        yield 'credentials' => ['https://user:pass@api.furni.info/v1'];
    }

    #[DataProvider('invalidBaseUrls')]
    public function test_invalid_base_urls_are_rejected(string $url): void
    {
        $this->expectException(ConfigurationException::class);
        new Config(baseUrl: $url);
    }

    public function test_the_api_key_is_never_dumped(): void
    {
        $config = new Config(apiKey: 'v4.local.super-secret-token');

        self::assertTrue($config->hasApiKey());
        self::assertStringNotContainsString('super-secret-token', print_r($config, true));
        self::assertStringNotContainsString('super-secret-token', var_export($config->__debugInfo(), true));
        ob_start();
        var_dump($config);
        self::assertStringNotContainsString('super-secret-token', (string) ob_get_clean());
    }

    public function test_api_keys_cannot_be_serialized(): void
    {
        $this->expectException(\LogicException::class);
        serialize(new Config(apiKey: 'v4.local.secret'));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace only' => ['   '];
        yield 'embedded newline' => ["v4.local.abc\ndef"];
    }

    #[DataProvider('invalidKeys')]
    public function test_invalid_keys_fail_fast(string $key): void
    {
        $this->expectException(ConfigurationException::class);
        new Config(apiKey: $key);
    }

    public function test_extra_headers_are_kept(): void
    {
        $config = new Config(headers: ['X-Perimeter-Id' => 'abc', 'X-Other' => 'def']);

        self::assertSame(['X-Perimeter-Id', 'X-Other'], $config->headers->names);
        self::assertSame(['X-Perimeter-Id' => 'abc', 'X-Other' => 'def'], $config->headers->reveal());
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function forbiddenHeaders(): iterable
    {
        yield 'authorization' => [['Authorization' => 'Bearer other']];
        yield 'accept, any case' => [['accept' => 'text/html']];
        yield 'user agent' => [['User-Agent' => 'x']];
        yield 'conditional' => [['If-None-Match' => '*']];
        yield 'header injection' => [['X-Evil' => "a\r\nAuthorization: b"]];
        yield 'bad name' => [['Bad Name' => 'x']];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('forbiddenHeaders')]
    public function test_managed_or_malformed_headers_are_rejected(array $headers): void
    {
        $this->expectException(ConfigurationException::class);
        new Config(headers: $headers);
    }

    public function test_app_name_must_be_a_product_token(): void
    {
        self::assertSame('MyFansite/2.1', (new Config(appName: 'MyFansite/2.1'))->appName);

        $this->expectException(ConfigurationException::class);
        new Config(appName: "My Fansite\r\n");
    }

    public function test_timeouts_must_be_positive(): void
    {
        $this->expectException(ConfigurationException::class);
        new Config(timeout: 0);
    }

    public function test_configuration_errors_are_furni_exceptions(): void
    {
        try {
            new Config(baseUrl: 'nope');
            self::fail('expected ConfigurationException');
        } catch (FurniException $e) {
            self::assertInstanceOf(ConfigurationException::class, $e);
        }
    }

    public function test_front_door_builds_a_client(): void
    {
        $transport = new MockTransport();
        $client = Furni::client('v4.local.key', baseUrl: 'https://api.example.test/v1', appName: 'Test/1', headers: ['X-A' => 'b'], transport: $transport);

        self::assertSame('https://api.example.test/v1', $client->config()->baseUrl);
        self::assertSame('Test/1', $client->config()->appName);
        self::assertSame($transport, $client->runtime()->transport);
    }
}
