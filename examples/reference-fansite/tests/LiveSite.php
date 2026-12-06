<?php

declare(strict_types=1);

namespace FurniClub\Tests;

use Furni\Cache\Cache;
use Furni\Furni;
use Furni\Http\Request as SdkRequest;
use Furni\Testing\MockTransport;
use FurniClub\Config;
use FurniClub\Request;
use FurniClub\Response;
use FurniClub\Site;

/**
 * The site in LIVE mode, with the SDK on a scripted transport: what a page asks the API for, and
 * what it shows for each answer. No network.
 */
final class LiveSite
{
    public const KEY = 'fk_test_do-not-print-me-7f3a';

    public readonly MockTransport $transport;

    private readonly Site $site;

    /** @param (callable(SdkRequest): \Furni\Http\Response)|null $answer */
    public function __construct(?callable $answer = null, string $hotel = 'nl')
    {
        $this->transport = new MockTransport($answer);
        $config = Config::fromArray(dirname(__DIR__), ['mode' => 'live', 'hotel' => $hotel, 'images' => 'off', 'api' => ['key' => self::KEY, 'headers' => ['CF-Access-Client-Secret' => 'cf-secret-also-hidden']]]);
        $client = Furni::client(self::KEY, transport: $this->transport, cache: Cache::none());
        $this->site = new Site($config, static fn(): \Furni\Client => $client);
    }

    public function get(string $pathAndQuery): Response
    {
        return $this->site->handle(Request::to($pathAndQuery));
    }

    /** @return list<array{path: string, query: array<string, string>}> */
    public function sent(): array
    {
        return array_map(static fn(SdkRequest $r): array => [
            'path' => (string) preg_replace('~^.*/v1~', '', (string) parse_url($r->url, PHP_URL_PATH)),
            'query' => MockTransport::queryOf($r),
        ], $this->transport->sent());
    }
}
