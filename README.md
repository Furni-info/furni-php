# furni/furni-php

The official PHP SDK for [Furni.info](https://furni.info), the Habbo developer platform.

> **Status: beta (1.0.0-beta.6).** The platform status resources, and the furni, clothing, bundle,
> recipe, crackable, figure, market, user, room, group, shop, badge and render families are
> implemented, with caching, pagination, enrichment, concurrency, feeds, events and logging.

```bash
composer require furni/furni-php:^1.0@beta
```

(`@beta`: only beta releases of 1.0 exist so far, and Composer will not select one without it.)

**For an LLM agent:** after installing, read `vendor/furni/furni-php/docs/llms.txt`. It indexes the guides, the method reference and the model reference, which ship in the package and match the installed version.

**Start with the [guides](docs/guides/README.md):** getting started, hotel context, search and
enrichment, pagination, errors, caching, quota, testing, diagnostics, optimization, Laravel and
the live market.

```php
use Furni\Furni;
use Furni\Hotel;

$client = Furni::client(getenv('FURNI_API_KEY'));

$health = $client->meta()->health()->get();
$health->isOk();

foreach ($client->hotels()->list() as $hotel) {
    echo $hotel->name, ': shop ', $hotel->summary->lane('shop')?->state->value, PHP_EOL;
}

$shop = $client->hotel(Hotel::NL)->coverage()->filter(dataset: 'shop')->first();
$shop?->lastSuccessAt;                    // when Furni.info last observed the NL shop

// Anything not modelled yet is reachable through the raw client, with authentication,
// retries, rate-limit tracking and typed errors handled for you:
$throne = $client->raw()->get('/furni/throne', ['hotel' => 'nl']);
$throne->meta()->freshness->asOf;         // when Furni.info observed the data
```

## Enrichment, concurrency and introspection

```php
use Furni\HotelData;

$hotels = $client->hotels()->with(HotelData::Presence)->list();   // ONE request: ?include=presence
$hotels->for(Hotel::NL)?->presence->online->confirmed;            // relation data: no further request
$hotels->for(Hotel::NL)?->presence ?? null;                       // never throws, even if not loaded
$hotels->for(Hotel::NL)?->relation(HotelData::Presence)->state;   // Loaded, NotRequested, Unavailable…

echo $client->hotels()->with(HotelData::Presence)->plan();        // what it will do, before any I/O
$hotels->execution()->summary();                                   // what it did: dispatched, cached, coalesced…

[$health, $changes] = $client->concurrently(                       // independent work, at the same time
    fn() => $client->meta()->health()->get(),
    fn() => $client->meta()->changelog()->take(20)->list(),
);
```

- **Relations are requested explicitly with `with()`.** Reading a relation that was not requested
  throws `RelationNotLoadedException`, with the fix in its message.
- **Relation work runs after the root succeeds.** It is deduplicated and scheduled concurrently
  over one connection pool, and paced to your rate-limit budget.
- **Fan-out is capped.** A query that could fan out to more than 100 relation requests is refused
  before sending anything; raise the limit explicitly with `->fanOutLimit(n)`.

## Pagination and streaming

```php
use Furni\Enums\ChangelogKind;

$changelog = $client->meta()->changelog();

$page = $changelog->page(limit: 20);                                    // exactly one request
if ($page->nextCursor !== null) {                                       // null would start over
    $next = $changelog->page(limit: 20, cursor: $page->nextCursor);    // continue the same query
}
$page->hasMore; $page->total;                                           // pure data: no I/O on a Page

$recent = $changelog->take(250)->list();       // bounded, eager: limit=200, then limit=50, then stop
$latest = $changelog->first();                 // exactly one request, limit=1

foreach ($changelog->filter(kind: ChangelogKind::Deprecated)->stream() as $entry) {
    // lazy: 200 per request, fetched only as you iterate; break and nothing more is fetched
}
```

Unbounded collections have no `list()` (bound them with `take(n)`). A stream is single-use; ask
the query for a new one. Cursors are opaque: pass `nextCursor` back unchanged. `first()` is exactly
one request. In the rare case of an empty page that still has a next cursor, it throws rather than
follow it; use `take(1)->list()` or `stream()` when you want continuation.

## Caching

The client is a private HTTP cache. It honours the server's `Cache-Control: max-age`, so a fresh
repeat makes no request and costs nothing. Stale representations are revalidated with their ETag;
a `304` is still charged, but it avoids transferring the body again.

It never stores:
- `no-store` or `private` responses;
- errors;
- `/meta/quota`.

```php
use Furni\Cache\Cache;

$client = Furni::client($key);                                        // process memory (default)
$client = Furni::client($key, cache: Cache::files(__DIR__.'/cache'));  // persistent, zero dependencies
$client = Furni::client($key, cache: $psr16);                         // any PSR-16 cache

$client->withCache(Cache::revalidate())->hotels()->list();  // always ask the server
$client->withCache(Cache::bypass())->hotels()->list();      // no cache read or write

$hotels->response()->cache()->status;   // CacheStatus::Hit, Revalidated, Miss, ...
$hotels->meta()->freshness->asOf;       // when Furni.info observed the data: a different question
```

Keyed Furni.info data is public, so one cache may be shared by applications with different keys.
Entries never contain credentials. Pass `partitionCacheByKey: true` to keep entries per key.

## Diagnostics

```php
$client = Furni::client($key, logger: $psr3Logger);            // one debug line per request; warnings for retries and failures

$client->events()->listen(function (Furni\Events\Event $e): void {
    if ($e instanceof Furni\Events\RequestFinished) {
        // $e->operation, $e->status, $e->cache, $e->dispatched, $e->cost (null when unknown), $e->durationMs
    }
});
```

Events and logs never contain your key or configured header values, and they change nothing the
SDK does. See [guide 9](docs/guides/09-diagnostics-and-logging.md).

## Requirements

- PHP 8.2 or newer (tested on 8.2 – 8.5)
- Guzzle 7 (7.15.2+) or Guzzle 8 (8.0.1+): the SDK works with whichever your application already uses
- `ext-json`; `ext-curl` is strongly recommended (connection reuse and concurrency)

The tested combinations of PHP, Guzzle and the PSR interfaces are listed in
[docs/COMPATIBILITY.md](docs/COMPATIBILITY.md).

## Development

```bash
composer install
composer check        # coding style, PHPStan (max), PHPUnit (offline, deterministic)
```

## Development and quality assurance

This SDK is written against the published OpenAPI description of the Furni.info API, and its models, parameters and errors follow that contract. Every change runs through the CI in this repository: the unit tests, PHPStan at its strictest level, coding-standard checks, and the test suites of both example fansites.

Most of the implementation is written by AI coding agents, working within a design, specifications and tests set by Furni.info. The API surface, the quality bar and every release are our decisions, and the responsibility for the result is ours.

Found a bug, or something that doesn't match the docs? Please open an issue.

## License

MIT
