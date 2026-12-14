# 11. Laravel

The SDK has no Laravel dependency and needs no bridge package: it is a plain PHP library, and
Laravel's container, cache and logger fit its extension points. This recipe is four files.

**Checked against** Laravel 13.33.0 (with its Guzzle 8.2.0) and Laravel 12.69.2 (with its Guzzle
7.15.5), both on PHP 8.5.10, by `tools/verify-laravel-recipe.sh`. The script:
1. installs a fresh `laravel/laravel` application;
2. adds the SDK with a plain `composer require`, and fails if that changes any of the
   application's HTTP or PSR dependencies;
3. copies the files below verbatim;
4. runs `examples/laravel/verify.php` against recorded responses: no request reaches Furni.info.

The script checks each claim in this guide:
- the Laravel cache repository is a PSR-16 cache, and a log channel is a PSR-3 logger;
- the client is one singleton;
- the key comes from configuration;
- a repeat request is served from the Laravel cache store;
- the request line is logged, without the key;
- a missing furni is a 404;
- the job streams under the background profile.

Not executed: dispatching the job through a real queue worker, Octane, and stores other than
`file` (Redis, Memcached). Those rely on the same PSR-16 and container interfaces.

## Install

```bash
composer require furni/furni-php:^1.0@beta
```

The SDK works with Guzzle 7 (7.15.2+) and Guzzle 8 (8.0.1+), so it uses whichever your application
already has. Laravel 13 ships Guzzle 8 and Laravel 12 Guzzle 7. In both verified applications,
adding the SDK changed none of their other dependencies (docs/COMPATIBILITY.md lists the exact
versions).

Then add your key to `.env` (never to a config file or template):

```dotenv
FURNI_API_KEY=your-key
FURNI_APP_NAME=MyFansite/1.0
FURNI_CACHE_STORE=redis      # any store in config/cache.php; leave unset for memory only
FURNI_LOG_CHANNEL=stack      # leave unset for no SDK logging
```

## Configuration

**`config/furni.php`**

```php
<?php

declare(strict_types=1);

// config/furni.php. Credentials come from the environment (.env), never from this file.

return [
    // Your Furni.info API key. Keyless operations (health, changelog, coverage, figures) work without one.
    'key' => env('FURNI_API_KEY'),

    // The API root. Leave it alone unless Furni.info tells you otherwise.
    'base_url' => env('FURNI_BASE_URL', 'https://api.furni.info/v1'),

    // Your product token, sent in the User-Agent (e.g. "MyFansite/2.1").
    'app_name' => env('FURNI_APP_NAME'),

    // A persistent Laravel cache store for Furni.info representations, so the cache outlives one
    // PHP request. null: the SDK's in-process memory cache only.
    'cache_store' => env('FURNI_CACHE_STORE'),

    // The log channel for the SDK's request lines and warnings. null: no SDK logging.
    'log_channel' => env('FURNI_LOG_CHANNEL'),

    // Warn about the same uncacheable request sent more than 10 times a second. For development.
    'warn_repeated_requests' => (bool) env('FURNI_WARN_REPEATED_REQUESTS', false),
];
```

## The client, in the container

**`app/Providers/FurniServiceProvider.php`**

```php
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
```

Register the provider in `bootstrap/providers.php` (Laravel 11 and newer; in `config/app.php`
before that):

```php
return [
    App\Providers\AppServiceProvider::class,
    App\Providers\FurniServiceProvider::class,
];
```

**Lifetime.**
- **PHP-FPM.** The container, and so the client, lives for one PHP request. The in-memory cache
  dies with it, which is why `FURNI_CACHE_STORE` points the SDK at a Laravel cache store: fresh
  answers are then reused across requests.
- **Queue workers and Octane.** The singleton lives as long as the worker. That is what you want:
  one connection pool, one rate-limit picture, and one bounded in-memory cache (at most 1000
  entries) in front of the store.

**Cache.** Laravel's cache repository implements `Psr\SimpleCache\CacheInterface`, and
`Furni::client(cache:)` accepts any PSR-16 cache. The provider still checks the interface, so a
store that did not implement it would fail loudly rather than cache nothing. The SDK stores plain
JSON strings, and never your key.

**Logging.** `$app['log']->channel(…)` is a PSR-3 logger. The SDK writes one `debug` line per
request, and warnings for retries, 429s, 5xx and failures (guide 9). Set the channel's level to
`warning` in production if the debug lines are too many.

## A controller

**`app/Http/Controllers/FurniController.php`**

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Furni\Client;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Hotel;
use Illuminate\Http\JsonResponse;

/**
 * GET /furni/{hotel}/{classname}: one furni, localized to the hotel. The client is injected: the
 * provider decides how it is configured, and tests can swap the transport.
 */
class FurniController extends Controller
{
    public function show(Client $furni, string $hotel, string $classname): JsonResponse
    {
        try {
            $item = $furni->hotel(Hotel::fromInput($hotel))->furni()->find($classname);
        } catch (RateLimitExceededException $e) {
            // Your key's budget is spent for now: say so, and when to come back.
            return response()->json(['error' => 'busy'], 503, array_filter(['Retry-After' => $e->retryAfter()]));
        } catch (TemporarilyUnavailableException $e) {
            report($e); // the message carries Furni.info's request id, for support
            return response()->json(['error' => 'furni.info is unavailable'], 503);
        } catch (FurniException $e) {
            report($e);
            return response()->json(['error' => 'furni.info could not answer'], 502);
        }

        if ($item === null) {
            abort(404);
        }

        return response()->json([
            'classname' => $item->classname,
            'name' => $item->name,
            'observed_at' => $item->meta()->freshness->asOf->format(DATE_ATOM),
            'served_from' => $item->response()->cache()->status->value,
        ]);
    }
}
```

```php
// routes/web.php
Route::get('/furni/{hotel}/{classname}', [App\Http\Controllers\FurniController::class, 'show']);
```

The controller shows the error handling of guide 5:
- a missing furni is a 404 (`find()` returns null);
- a spent rate limit is a 503 with `Retry-After`;
- an outage is reported, with Furni.info's request id in the message.

## A background job

**`app/Jobs/SyncCatalogue.php`**

```php
<?php

declare(strict_types=1);

namespace App\Jobs;

use Furni\Client;
use Furni\Profile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * A queued catalogue sync. A job may wait (for a rate-limit window, for a 503 to pass), so it
 * says so explicitly with the background profile; web requests keep the interactive default.
 */
class SyncCatalogue implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function handle(Client $furni): void
    {
        // The watermark comes from the API's own stamps, never from now(): a row can become
        // visible after its stamp, and the overlap the SDK subtracts is what catches it.
        $stored = Cache::get('furni.catalogue.watermark');
        $delta = $furni->withProfile(Profile::background())->furni()->watch(is_string($stored) ? $stored : null)->poll();

        foreach ($delta as $entry) {  // one walk at 500 per page, each item once
            // Upsert $entry->classname, $entry->name, $entry->line… into your own table here.
        }

        Cache::forever('furni.catalogue.watermark', $delta->watermark->toString());
        logger()->info("Furni catalogue sync: {$delta->count()} changed item(s).");
    }
}
```

A job asks for `Profile::background()` explicitly. Nobody is waiting for it, so the SDK may wait
out a short rate-limit window or a 503 instead of throwing. Web requests keep the interactive
default. `watch()` walks the catalogue's changes at the maximum page size and returns the
watermark to store for the next run (guide 4). Never store `now()` as the next `changedSince`: a
row can surface after its stamp, and a wall-clock value would skip it.

## One market watch per hotel: a scheduled job

Guide 12's "One watch per hotel" in Laravel: the scheduler runs one poller, the cache holds the
table, and controllers read it. Both files are part of the verified recipe (the plain-PHP
version is `examples/guides/market-watch.php`).

**`routes/console.php`**

```php
<?php

declare(strict_types=1);

use App\Jobs\WatchMarket;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new WatchMarket('nl'))->everyMinute()->withoutOverlapping();
```

**`app/Jobs/WatchMarket.php`**

```php
<?php

declare(strict_types=1);

namespace App\Jobs;

use Furni\Client;
use Furni\Hotel;
use Furni\Profile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * One market watch per hotel (guide 12): the scheduler runs this every minute, the cache holds the
 * hotel's price table, and controllers only read it. The lock keeps a slow run from doubling up,
 * across servers when the cache store is shared.
 */
class WatchMarket implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(private string $hotel) {}

    public function handle(Client $furni): void
    {
        Cache::lock("furni.market.watch.{$this->hotel}.lock", 120)->get(function () use ($furni): void {
            $key = "furni.market.watch.{$this->hotel}";
            $state = Cache::get($key, ['watermark' => null, 'heads' => [], 'polls' => 0]);
            $prices = $furni->withProfile(Profile::background())->hotel(Hotel::fromInput($this->hotel))->market()->prices();

            $delta = $prices->watch($state['watermark'])->poll();
            foreach ($delta as $row) {
                $state['heads'][$row->classname()] = $row->head;   // upsert: the overlap repeats rows
            }
            $state['watermark'] = $delta->watermark->toString();
            if (++$state['polls'] % 10 === 0) {                     // expiries never appear in a delta
                foreach ($prices->watch($delta->watermark)->expired() as $row) {
                    unset($state['heads'][$row->classname()]);
                }
            }
            Cache::forever($key, $state);
        });
    }
}
```

`withoutOverlapping()` and `Cache::lock()` each stop a slow run from doubling up; the lock also
holds across servers when the cache store is shared (Redis, the database). A controller reads
`Cache::get('furni.market.watch.nl')['heads']` and makes no Furni.info request.

## Testing

Bind a `MockTransport` before the client is first resolved. The provider uses it instead of the
network:

```php
use Furni\Client;
use Furni\Http\Transport;
use Furni\Testing\MockTransport;

public function test_the_furni_page(): void
{
    $this->app->instance(Transport::class, MockTransport::fixtures(base_path('tests/fixtures/furni')));
    $this->app->forgetInstance(Client::class);   // in case something resolved it already

    $this->get('/furni/nl/throne')->assertOk()->assertJson(['name' => 'Troon']);
}
```

Guide 8 explains fixture files and scripted answers.

## Diagnostics in development

Set `FURNI_WARN_REPEATED_REQUESTS=true` and a `FURNI_LOG_CHANNEL`. A loop that sends the same
uncacheable request more than ten times a second is then logged at `warning`, with the file and
line that made it (guide 9).
