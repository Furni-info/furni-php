# 19. Setting up a fansite

What to settle before a site that real visitors load goes live. Each point has a guide of its own; this
is the order to do them in.

## 1. A persistent cache, from the first page

The default cache is **process memory**, and on an ordinary PHP-FPM site memory is gone when the page
ends: every visit would repeat every request. Give the client a store that survives:

```php
use Furni\Cache\Cache;
use Furni\Furni;

// a directory outside the web root, writable by PHP
$client = Furni::client(getenv('FURNI_API_KEY'), appName: 'MyFansite/1.0', cache: Cache::files(__DIR__.'/../var/furni-cache'));

// or any PSR-16 cache you already run: Redis, APCu, your framework's
$client = Furni::client(getenv('FURNI_API_KEY'), appName: 'MyFansite/1.0', cache: $psr16Cache);
```

The file cache is the right start for one server. Use a shared PSR-16 store (Redis) when several servers
or workers serve the site, so they share what one of them fetched. How long an answer is reused is the
server's decision (its freshness and cache headers), not a number you pick; guide 6 explains it. A cache
hit costs nothing, so this is also the biggest saving on your budget.

## 2. What the limits mean for a page that makes N calls

Two limits shape a page:

- **Burst.** A bucket of `capacity` requests that refills at `refillPerSecond`. A page that sends several
  uncached requests together spends from it at once; if the bucket runs dry, the SDK waits briefly (an
  interactive page waits at most about two seconds in total), and then the server answers 429.
- **Daily.** A budget of cost units per day for the key (and the account behind it).

Each request spends its **cost**, which the server reports (`X-RateLimit-Cost`), so a page's price is the
sum of its uncached calls. Read your key's numbers instead of assuming them, since they are set per key
and can change:

```php
$quota = $client->meta()->quota()->get();      // one request: ask it rarely, not on every page
$quota->limits->burstCapacity;                 // the bucket's size
$quota->limits->burstRefillPerSecond;          // how fast it refills
$quota->limits->dailyRequests;                 // the key's effective daily number
$quota->burst->remaining;                      // what is left now

$client->rateLimits->layer('burst')?->remaining;   // the last response's picture: free to read
```

To keep a page inside the bucket: cache (section 1); ask for what the page shows (`with()`, one
`hotels.search` instead of five lookups); and look before you leap with `$query->estimatedCost()` and,
after the fact, `$result->execution()->cost` (guides 7 and 10). Keyless calls (renders, figures, badge art,
health, changelog, coverage, feeds) cost 0, but the burst and per-address layers still apply to them
(guide 18).

## 3. A clean "busy" page

When a limit is hit, the SDK throws instead of hanging. Catch the retryable errors once, at the edge of
your page, and show a calm page with the server's own wait:

```php
use Furni\Exceptions\QuotaExceededException;
use Furni\Exceptions\RetryableException;

try {
    $page = renderHome($client);
} catch (RetryableException $e) {      // a 429 rate limit, or a 503: try again soon
    http_response_code(503);
    header('Retry-After: '.($e->retryAfter() ?? 30));
    $page = 'Busy right now: back in a moment.';
}
```

`retryAfter()` is the server's advice in seconds, null when it gave none. A daily limit can mean hours, so
cap what you tell visitors. A full resource quota (`QuotaExceededException`) is not a wait: it needs
you to free something. Everything else is a `FurniException` (guide 5).

Before launch, run the page once with `$client->events()` or the execution report (guide 9) and check
how many requests it sent on a cold cache and on a warm one.
