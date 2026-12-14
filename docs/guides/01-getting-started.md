# 1. Getting started

## Install

```bash
composer require furni/furni-php:^1.0@beta
```

The `@beta` is there because only beta releases of 1.0 exist so far, and Composer will not select one
without it; once 1.0 is tagged stable, a plain `composer require furni/furni-php` works.

It needs PHP 8.2 or newer, with the `json` extension. `curl` is recommended.

## One client, reused

```php
use Furni\Cache\Cache;
use Furni\Furni;

$client = Furni::client(getenv('FURNI_API_KEY'), appName: 'MyFansite/1.0', cache: Cache::files(__DIR__.'/var/furni-cache'));
```

The `cache:` is there from day one: the default cache lives in process memory, which an ordinary PHP-FPM
site loses at the end of every page (guide 6, and guide 19 for a site that real visitors load). A
script can leave it out.

**One name, two meanings.** `Furni\Furni` is the client's entry class, and `Furni` is also the root
namespace. After `use Furni\Furni;`, a relative `Furni\Enums\PriceState` in the same file means
`Furni\Furni\Enums\PriceState` and fails with "class not found". Write one `use` line per class
(`use Furni\Enums\PriceState;`) or start the name with a backslash (`\Furni\Enums\PriceState`). The
method reference ends with the namespace of every class.

Create the client **once** per process and pass it to the code that needs it. It owns:
- the connection pool;
- the cache;
- the rate-limit picture.

Creating a new client for every call throws all of that away.

Keep the key out of your source code: read it from the environment or your framework's
configuration.

Name your application, so Furni.info can tell its traffic apart and contact you about it. The name
is a product token, `Name/version` (letters, digits and `!#$%&'*+.^_`|~-`, no spaces), and goes in
front of the SDK's own in the `User-Agent`:

```php
$client = Furni::client(getenv('FURNI_API_KEY'), appName: 'MyFansite/2.1');
// User-Agent: MyFansite/2.1 furni-php/…
```

An invalid token (`'My Fansite'`, `'MyFansite 2.1'`) throws `ConfigurationException` when the
client is created.

Without a key, the keyless operations still work: `meta()->health()`, `meta()->changelog()`,
`coverage()` and `figures()`.

```php
$anonymous = Furni::client();
```

## First calls

Executed in CI: `examples/guides/getting-started.php`.

```php
$health = $client->meta()->health()->get();
echo "API status: {$health->api->value}\n";

$nl = $client->hotel(Hotel::NL);
$throne = $nl->furni()->get('throne');
echo "{$throne->classname} is called “{$throne->name}” on NL\n";
echo 'Observed at: '.$throne->meta()->freshness->asOf->format('Y-m-d H:i')." UTC\n";

$again = $nl->furni()->get('throne');
echo 'Second lookup came from: '.$again->response()->cache()->status->value."\n";   // hit
```

What happened on the network:
1. **Health.** One request. It is keyless and free.
2. **The throne.** One request, with `hotel=nl`, so the name is Dutch (“Troon”).
3. **The throne again.** No request at all: the response was cacheable and still fresh, so the
   SDK answered from its cache. Nothing was charged.

## The shape of every call

Every call reads left to right:

```text
$client  ->hotel(Hotel::NL)  ->furni()  ->filter(…)->sortBy(…)->with(…)  ->page() / list() / get() / stream()
context                      resource   modifiers (no request yet)        terminal (the request happens here)
```

- **Nothing happens before the terminal.** Building a query makes no request, so you can keep one
  and reuse it.
- **Queries are immutable.** Every modifier returns a new query.
- **The terminal is the only place that talks to the network.** It returns a typed result.

Every top-level result also carries three things:
- `meta()`: what Furni.info says about the data (freshness, availability, coverage);
- `response()`: the HTTP response (status, request id, cost, cache status);
- `execution()`: what the SDK did to get it (guide 9).

Next: [Hotels and the resource families](02-hotels-and-resources.md).
