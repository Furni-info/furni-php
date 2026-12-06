<?php

declare(strict_types=1);

namespace App\Providers;

use Furni\Client;
use Furni\Diagnostics\RepeatedRequests;
use Furni\Furni;
use Furni\Http\Transport;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Psr\SimpleCache\CacheInterface;

/**
 * One Furni.info client per application container, configured from config/furni.php.
 *
 * - Ordinary PHP-FPM requests: the container, and so the client, lives for one request. Its
 *   in-memory cache dies with it; set FURNI_CACHE_STORE to keep representations across requests.
 * - Long-running processes (queue workers, Octane): the singleton lives as long as the worker,
 *   which is what you want: one connection pool, one rate-limit picture, one bounded cache.
 */
class FurniServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, static function (Application $app): Client {
            $config = $app['config']['furni'];

            return Furni::client(
                $config['key'],
                baseUrl: $config['base_url'],
                appName: $config['app_name'],
                cache: self::cache($app, $config['cache_store']),
                logger: $config['log_channel'] === null ? null : $app['log']->channel($config['log_channel']),
                repeatedRequests: $config['warn_repeated_requests'] ? new RepeatedRequests() : null,
                // Tests bind a Furni\Testing\MockTransport; production uses the SDK's default (Guzzle).
                transport: $app->bound(Transport::class) ? $app->make(Transport::class) : null,
            );
        });
    }

    /** A Laravel cache store as the SDK's PSR-16 store, or null for the in-process memory cache. */
    private static function cache(Application $app, ?string $store): ?CacheInterface
    {
        if ($store === null) {
            return null;
        }
        $repository = $app['cache']->store($store);
        // Laravel's cache Repository implements PSR-16 (checked for this recipe); fail loudly if a
        // future version or a custom store does not, rather than silently caching nothing.
        if (! $repository instanceof CacheInterface) {
            throw new \LogicException("The Laravel cache store \"{$store}\" is not a PSR-16 cache.");
        }

        return $repository; // Furni::client(cache:) accepts any PSR-16 cache
    }
}
