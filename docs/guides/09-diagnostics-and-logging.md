# 9. Diagnostics and logging

Four questions, and where the answers are:

| Question | Tool | Costs a request? |
|---|---|---|
| What *could* this call do? | `$query->plan()`, `$query->estimatedCost()` | no |
| What *did* this call do? | `$result->execution()` | no |
| What did *this response* say? | `$result->response()` | no |
| What is the SDK doing, across my whole app? | `$client->events()`, a PSR-3 `logger:` | no |

None of them makes a request, retries anything, or changes what the SDK does. You don't need any of
them to use the SDK: they are there when something surprises you.

Executed in CI: `examples/guides/diagnostics.php`.

## Before: `plan()` and `estimatedCost()`

```php
$query = $client->hotel(Hotel::COM)->furni()->search('angel')->with(FurniData::Revisions);

echo $query->plan();
$estimate = $query->estimatedCost();   // CostEstimate: min, max, basis
```

```text
Plan for furni.search (list)
  root        /furni/search  1 request
  relations   FurniData::Revisions → furni.revisions (complete paged relation), up to 15 request(s); …
  fan-out     initial 15 (limit 100) ok; continuation pages are checked against the limit as they are discovered
  cost        0 to 16 (default)
```

A plan is what the SDK *may* do: the most requests the query can need. An estimate is **not a
price**:
- `min` is 0, because every request could be a fresh cache hit;
- `max` assumes none is;
- `basis` says where each cost came from. `Learned` means from an earlier response's
  `X-RateLimit-Cost`, in this process. `Default` means the cost the contract declares for the
  operation (and for each embed: `HotelData::Presence` adds one), until a response says otherwise.
  `Mixed` is both.

Costs are server policy. Read them from responses; don't copy them into your code.

## After: `execution()`

```php
$matches = $query->list();
$report = $matches->execution();

echo $report->summary();
// 3 logical request(s), 3 dispatched (0 retries), 0 from cache, 0 revalidated, 0 coalesced,
// 0 deduplicated, 0 relation(s) without a request, cost 3, 2 wave(s)
```

| Field | Counts |
|---|---|
| `requests` | **logical** requests: one per thing the call needed (the root, each page, each relation) |
| `network` | **physical** dispatches actually sent: retries and 304 revalidations included; cache hits and coalesced requests excluded |
| `retries` | attempts beyond the first |
| `cacheHits` | logical requests answered from the cache: no dispatch, no cost |
| `revalidated` | answered by a 304: dispatched and charged, but no body was sent |
| `coalesced` | shared another caller's identical request already in flight (guide 10) |
| `deduplicated` | planned requests that were identical to another in the same call: never made |
| `skipped` | relations that needed no request (served by the root, embedded by the server, or impossible) |
| `cost` | the sum of `X-RateLimit-Cost` over this call's own dispatches |
| `waves` | sequential rounds: the root, then its relations |
| `steps` | one `ExecutionStep` per logical request: operation, URL, status, cache status, request id, cost, attempts |

Planned and actual differ, and that is normal. The plan said "up to 16"; the call cost 3 because
fewer items matched than the maximum. Run it again and it costs 0, all from the cache.

**Requests are not cost.** Ten cache hits are ten logical requests, zero dispatches and zero cost.
One retried request is one logical request and two dispatches, each charged as the server reports it
(a connection that failed before any answer reports no cost).

**Where the time went.** Each attempt of a step carries `timings` (`TransferTimings`): when name
resolution, the TCP connect and the TLS handshake finished, and when the first byte arrived, in
milliseconds from the start of the transfer. A slow first byte with a quick connect is a slow
server; a slow connect is the network.

```php
foreach ($report->steps as $step) {
    foreach ($step->attempts as $attempt) {
        $t = $attempt->timings;
        echo "{$step->operation}: connect {$t?->connectMs} ms, TLS {$t?->tlsMs} ms, first byte {$t?->firstByteMs} ms\n";
    }
}
```

A timing is null when it is not known, never 0: without `ext-curl`, over plain HTTP for TLS, for a
cache hit (no attempt at all) and for a coalesced request (it made no transfer of its own). A
reused connection reports connect and TLS near 0, which is what they took.

For one response rather than the whole call, use `response()`: `status()`, `requestId()`, `cost()`,
`cache()`, `attempts()`, `attemptLog()`, `coalesced()`, `rateLimit()`, `deprecation()`. Every relation
value has its own `response()` too.

### Deprecations

When a route or behaviour you used is deprecated, the response says so (`Deprecation`, `Sunset` and
a `Link` with `rel="deprecation"`). `$result->deprecation()` returns it, or null:

```php
$notice = $client->hotel(Hotel::NL)->furni()->item('rare_dragonlamp')->get()->deprecation();
if ($notice !== null) {
    $log->warning('Deprecated until '.$notice->sunsetAt?->format('Y-m-d').': '.$notice->link);
}
```

`deprecatedAt`, `sunsetAt` and `link` are each null when the response did not give them. The old
behaviour keeps working until `sunsetAt`; `$client->meta()->changelog()` lists every change.

## While it runs: events

```php
use Furni\Events\Event;
use Furni\Events\RequestFinished;

$client->events()->listen(function (Event $e) use ($metrics): void {
    if ($e instanceof RequestFinished) {
        $metrics->increment('furni.requests', ['op' => $e->operation, 'cache' => $e->cache->value]);
        $metrics->increment('furni.cost', $e->cost ?? 0);
    }
});
```

A listener receives every event. Pick the ones you need with `instanceof`, and remove a listener
with `forget($listener)`.

| Event | Emitted | Key fields |
|---|---|---|
| `AttemptFinished` | once per **physical** dispatch, when its answer (or transport failure) arrives | `attempt`, `status` or `failure`, `requestId`, `cost`, `durationMs`, `timings` (its `toArray()` flattens them to `dnsMs`, `connectMs`, `tlsMs`, `firstByteMs`) |
| `RetryScheduled` | when the SDK decides to retry that attempt | `attempt`, `reason` (`transport`, `rate`, `unavailable`), `waitSeconds` |
| `RequestFinished` | once per **logical** request that produced a response, even an error status | `status`, `cache`, `dispatched`, `cost`, `coalesced`, `requestId`, `sharedRequestId`, `durationMs` |
| `RequestFailed` | once per logical request that ended in an exception before a usable response | `error` (the exception's class), `message`, `status`, `dispatched`, `cost`, `durationMs` |
| `RepeatedRequestDetected` | the opt-in warning (below) | `count`, `threshold`, `windowSeconds`, `callSite` |

Every event has:
- `call`, which correlates one logical request's events (`c17`; the SDK's own counter, never
  sent anywhere);
- `operation` (`furni.show`, or null for a raw call to an unknown path);
- `method`;
- `url`.

How to read them:
- **A cache hit** is one `RequestFinished` with `cache` `hit`, `dispatched` 0 and `cost` 0, and no
  `AttemptFinished`. It is never reported as a request that was sent.
- **A revalidation** is an `AttemptFinished` with status 304, then `RequestFinished` with `cache`
  `revalidated`, status 200 and the 304's cost.
- **A coalesced request** is `RequestFinished` with `coalesced` true, `dispatched` 0, `cost` 0 and
  `sharedRequestId`. The shared dispatch is reported once, by its leader.
- **A 404 or an unretried 429** is a `RequestFinished` with that status. The SDK turns it into an
  exception afterwards. `RequestFailed` is for calls that never got a usable response: a transport
  failure, a spent deadline, a missing key.
- **Unknown stays unknown.** `cost` is `null` when requests were sent and none reported a cost; it
  is 0 only when nothing was sent.

**Events agree with `execution()`.** They are emitted from the same records:
- each call's `RequestFinished` events are its `steps`;
- the sum of their `dispatched` is `network`;
- the number of `AttemptFinished` events is `network`;
- the sum of their `cost` is `cost`.

A `RequestFailed` with `dispatched` 0 (a missing key, say) has no step, because no request was
made.

**Ordering.** Within one logical request, the order is fixed:
1. `AttemptFinished` #1;
2. then, for each retry, `RetryScheduled` followed by the next `AttemptFinished`;
3. finally `RequestFinished` or `RequestFailed`.

Across concurrent work (`concurrently()`, enrichment), the events of different requests interleave
in the order the scheduler processes their responses. That is not necessarily the order the
server answered, and there is no total order across requests. Correlate with `call`.

Listeners run synchronously, while the SDK call is in progress, so keep them fast. Send metrics
asynchronously if they are slow.

**If a listener throws**:
- the SDK call is not affected: you get its result, or its own exception, as if nothing happened
  (fail-fast cancellation of a `concurrently()` batch still passes through a listener that was
  running inside a cancelled task);
- the remaining listeners still run;
- the failure is reported to the logger at `error` level;
- a logger that throws is ignored, so a failure can never loop.

Test your listeners directly.

**Calls inside a listener.** A listener may use the SDK, and the work runs normally. Its events are
not delivered, to any listener or to the logger, so a listener cannot trigger itself forever. This
includes concurrent work the listener starts: the tasks of its `concurrently()` or enriched calls,
and any groups they start in turn, stay silent too. Unrelated tasks running at the same time keep
all their events. The silence ends with the listener's work, whether it succeeded, failed or was
cancelled.

## Logging

Any PSR-3 logger (Monolog, Laravel's `Log`, …):

```php
$client = Furni::client($key, logger: $logger);
```

| Level | Line |
|---|---|
| `debug` | one line per logical request: `Furni furni.show GET /v1/furni/throne: 200, cache miss, 1 attempt(s), cost 1, 42 ms, request 01K…` (a hit: `served from the cache, no request`) |
| `warning` | a retry decision, a 429 or 5xx that was returned, a failed request, the repeated-request warning |
| `error` | one of your event listeners threw |

The log context holds the event's fields. It never includes:
- a key or an `Authorization` value;
- a header or a body;
- a request or configuration object.

The message shows the path without its query string.

## The repeated-request warning (opt-in)

Some repeats cannot be absorbed by any cache:
- `meta()->quota()` in a loop;
- `find()` on the same missing item for every row (error answers may not be cached).

For development, the SDK can point them out:

```php
use Furni\Diagnostics\RepeatedRequests;

$client = Furni::client($key, logger: $logger, repeatedRequests: new RepeatedRequests());
// options: threshold: 10, windowSeconds: 1.0, quietSeconds: 60.0, maxKeys: 128
```

```text
warning: Furni meta.quota GET /v1/meta/quota was sent 11 times within 1.0 s (more than 10) and cannot be cached,
from /app/src/Page.php:42. Each one is a real request: remember the result, or deduplicate the inputs.
```

- **What counts.** A logical request that was actually sent **and** whose answer may not be cached,
  per method and URL (query included). Cache hits, coalesced requests and retries do not count: a
  request retried three times is still one. Requests you send with `Cache::bypass()` do not count
  either: you chose to skip the cache.
- **When it fires.** When a URL is sent more than `threshold` times within `windowSeconds`. The
  window is measured on a monotonic clock. The warning goes out as a `RepeatedRequestDetected`
  event and, with a logger, a `warning` line naming the first file and line outside the SDK. That
  URL then stays quiet for `quietSeconds`.
- **What it never does.** Delay, suppress, cache or deduplicate anything.
- **Cost.** When off (the default), nothing is tracked. When on, memory is bounded: at most
  `threshold + 1` timestamps for each of at most `maxKeys` URLs. The stack is read only when a
  warning fires, and without function arguments.

## Secrets stay out of diagnostics

Events, log lines and warnings never contain:
- your API key, or your feed token;
- the values of extra headers you configured (`headers:`, e.g. a development perimeter's
  credentials);
- cookies or `Authorization` values.

Credentials go only to the configured API origin (the base URL's scheme, host and port): extra
headers are left off any request to another origin, and a keyed request to another origin is
refused before it is sent. URLs never carry the key: it travels in a header. Free text (a transport error's message, a URL you
passed to `raw()`) is scrubbed of every configured secret, raw and URL-encoded, and of anything
shaped like a credential. Events are plain data, safe to serialize or send to a metrics service.

## `raw()`: a path the SDK does not model

`$client->raw()->get(string $path, array $query = []): RawResult` calls any Furni.info path through the
same pipeline as everything else: your key, the cache, retries, rate-limit tracking, redaction and the
typed exceptions all apply. Use it for an endpoint this SDK version has no method for yet, or to see a
response exactly as sent.

```php
$result = $client->raw()->get('/furni/throne', ['hotel' => 'nl']);   // path is relative to the base URL, starts with /
$result->data();                  // `data` exactly as received (arrays and scalars, no model)
$result->meta()->freshness->asOf; // the typed meta
$result->response()->requestId(); // status, headers, cost, cache status
```

The query takes scalars, booleans, dates, enums and lists (nulls are skipped); it does not go in the
path. It sits on a context, so `$client->withProfile(Profile::background())->raw()` waits like the
background profile. It does not build models and does not follow pages: walk a cursor yourself. Separately,
`raw()` on a *model* (`$throne->raw()`) is that object's fields exactly as received, for a field this SDK
version does not model.

## No global "last response"

There is no `$client->lastResponse()`. Under concurrency, "last" would belong to whichever task
happened to finish most recently, not to the call you are looking at. Use the result's own
`response()` and `execution()`, or events for the whole application.

Next: [Optimization and concurrency](10-optimization-and-concurrency.md).
