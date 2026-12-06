# 6. Caching and revalidation

## What the SDK does for you

Every response the server marks cacheable is kept, and reused while it is fresh:

1. **Fresh** (within the server's `max-age`): the SDK answers from the cache. **No request is made,
   and nothing is charged.**
2. **Stale, with an ETag**: the SDK asks the server "has it changed?" (`If-None-Match`). If not, the
   server answers `304 Not Modified`: no body is sent, and the stored copy is fresh again. A 304 is a
   real request, and **it is charged** like any other.
3. **Changed**: the server sends the new representation, which replaces the stored one.

The server decides what is cacheable, and for how long, with `Cache-Control`. Catalogue data is
cached for minutes to an hour; status data for seconds. Some things are never cached:
- `meta()->quota()` (`private, no-store`);
- error answers (a 404 is asked again every time);
- anything you bypass.

```php
$item = $client->furni()->get('throne');
$item->response()->cache()->status;       // CacheStatus::Miss, Hit, Revalidated, Refreshed, NotCacheable, Bypass
$item->response()->cache()->storedAt;     // when THIS APP stored it
$item->meta()->freshness->asOf;           // when FURNI.INFO observed the data: a different question
```

A cached representation is exactly as old as its `asOf` says, however recently your app stored it.

### How fresh each family stays

The server derives `Cache-Control` from each operation's cadence class, so the
class says roughly how long a response is reused before the SDK asks again, and when the server
itself calls the data `stale`. The `max-age` in the response header is the authority; the numbers
here are the contract's targets, not promises.

| cadence | target age | stale after | operations |
|---|---|---|---|
| `realtime` | < 10 s | > 60 s | `meta.health`, `meta.quota` |
| `near_realtime` | < 60 s | > 5 min | `furni.market`, `furni.market.events`, `hotels.index`, `hotels.presence`, `insights.deals`, `market.events`, `market.prices`, `market.stats`, `meta.coverage`, `users.outfit`, `users.presence`, `users.resolve`, `users.sessions` |
| `warm` | < 5 min | > 30 min | `activity.feed`, `badges.owners`, `clothing.colors`, `clothing.popular`, `clothing.popularity`, `clothing.wearers`, `furni.market.offers`, `furni.market.serials`, `furni.upcoming`, `groups.search`, `hotels.show`, `insights.movers`, `insights.trending`, `market.ltd`, `market.offers`, `rooms.resolve`, `users.badges`, `users.friends`, `users.friends.events`, `users.groups`, `users.mottos`, `users.outfits`, `users.search`, `users.show`, `users.timeline`, `users.wardrobe` |
| `batch` | per published cadence | 2× cadence | `achievements.list`, `achievements.show`, `badges.index`, `badges.show`, `bundles.index`, `bundles.show`, `clothing.index`, `clothing.show`, `crackables.index`, `crackables.show`, `effects.list`, `figures.palettes`, `figures.sets`, `furni.bundles`, `furni.categories`, `furni.index`, `furni.line`, `furni.lines`, `furni.loot`, `furni.market.history`, `furni.names`, `furni.recipes`, `furni.resolve`, `furni.revisions`, `furni.search`, `furni.show`, `groups.members`, `groups.members.events`, `groups.resolve`, `groups.show`, `hand_items.list`, `insights.leaderboards`, `insights.volume`, `meta.changelog`, `presence.history`, `recipes.index`, `recipes.show`, `recipes.table`, `recipes.tables`, `rooms.names`, `rooms.owners`, `rooms.ratings`, `rooms.search`, `rooms.show`, `shop.history`, `shop.limited`, `shop.offers`, `shop.page`, `shop.pages`, `users.achievements`, `users.groups.events`, `users.levels`, `users.names`, `users.rooms`, `users.rooms.events` |
| `static` | n/a | n/a | `clothing.parts`, `figures.decode`, `figures.encode`, `furni.revision`, `furni.visual`, `render.room.decor` |

Two consequences for a page: a profile or a book page served from the cache can be minutes old
by design (`warm`), and a presence or price-head widget is re-asked within a minute
(`near_realtime`). Private profiles and account resources are `private, no-store`: never stored.

## Where the cache lives

The default is **process memory** (at most 1000 entries, least recently used first). That is right
for a CLI script or a long-running worker. On an ordinary PHP-FPM site, memory dies at the end of
every page, so give the SDK a persistent store:

```php
use Furni\Cache\Cache;

$client = Furni::client($key, cache: Cache::files(__DIR__.'/../var/furni-cache'));   // a directory
$client = Furni::client($key, cache: $psr16Cache);                                  // any PSR-16 cache (Redis, APCu, Laravel…)
$client = Furni::client($key, cache: Cache::none());                                // no cache at all
```

Stale entries are kept for a day (`cacheRetention`) so that they can still be revalidated with a
cheap 304. Nothing stored contains your key. Keyed Furni.info data is public, so one cache can be
shared by several keys. With `partitionCacheByKey: true`, entries are kept apart per key.

## Asking the server explicitly

```php
$fresh = $client->withCache(Cache::revalidate())->furni()->get('throne');   // always ask (a 304 if unchanged; charged)
$raw   = $client->withCache(Cache::bypass())->furni()->get('throne');       // neither read nor write the cache
```

Use `revalidate()` right after you know data changed. Use `bypass()` for debugging. In normal code
you need neither: the server's `max-age` already says how long data stays fresh.

## Three things that avoid duplicate work

They are different mechanisms, and they do not replace each other:

| Mechanism | Scope | Saves |
|---|---|---|
| **Plan deduplication** | one call | the same planned request twice (`getMany(['a', 'a'])`, two results sharing a relation) |
| **HTTP cache** | the client's cache store | repeating a completed request while it is fresh |
| **In-flight coalescing** | the client, while a request is outstanding | concurrent identical requests share one (guide 10) |

None of them can help with a response that may not be cached, such as a loop calling
`meta()->quota()`, or `find()` on the same missing item. The opt-in repeated-request warning
(guide 9) points such loops out.

Next: [Quota, profiles and retries](07-quota-profiles-retries.md).
