<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Furni;
use FurniClub\Fixtures\FixtureApi;

/**
 * Creates the one SDK client a request uses.
 *
 * - **Live:** the real API, with a persistent file cache in `var/cache` (outside the document
 *   root), so a fresh answer is reused across page views and costs nothing.
 * - **Fixture:** the same SDK on the in-process sample API. It makes no network request, and
 *   there is no path from a live failure to fixture data.
 */
final class ClientFactory
{
    public const APP_NAME = 'FurniClub/0.1';

    public static function create(Config $config): Client
    {
        if ($config->isFixture()) {
            return Furni::client('fixture-mode', appName: self::APP_NAME, transport: FixtureApi::transport($config->root.'/fixtures/dataset.json'), cache: Cache::memory());
        }
        if ($config->problems !== [] || $config->apiKey() === null) {
            throw new NotConfigured($config->problems);
        }

        return Furni::client(
            $config->apiKey(),
            baseUrl: $config->baseUrl,
            appName: self::APP_NAME,
            headers: $config->headers(),
            cache: Cache::files($config->varDir('cache/furni')),
        );
    }
}
