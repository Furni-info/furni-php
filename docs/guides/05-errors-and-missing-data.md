# 5. Errors and missing data

Executed in CI: `examples/guides/errors.php`.

## Four different answers

"There is nothing to show" can mean four different things, and a good page tells them apart.

| Answer | What it means | How you see it |
|---|---|---|
| **Missing** | the thing does not exist | `find()` returns `null`; `get()` throws `NotFoundException` |
| **Empty** | it exists, and Furni.info knows it has none | an empty value (`isEmpty()`), with availability `known_empty` and a reason |
| **Unavailable** | Furni.info has no data to serve for it right now | `DataUnavailableException`, or a relation in the `Unavailable` state, with the availability attached |
| **Incomplete** | the data is there but partial | `complete: false` on a valuation (a lower bound), `stale` availability, `null` for unknown fields |

```php
$item = $client->furni()->find($classname);
if ($item === null) {
    // missing: a 404 page
}

$item = $client->furni()->with(FurniData::Bundles)->get('throne');
if ($item->bundles->isEmpty()) {
    // empty, and known to be: "not in any bundle"
    $item->bundles->meta()->availability->reason;   // e.g. "not-in-any-bundle"
}

$availability = $item->meta()->availability;
$availability->state;       // AvailabilityState::Available, KnownEmpty, Stale, NotCollected, …
$availability->isStale();   // the data is older than its usual cadence: show it, and say so
```

Never turn "unknown" into "none": `null` loot odds are unknown odds, not zero. Never turn "empty"
into "missing": an item in no bundle still exists.

## Exceptions

Every exception the SDK throws implements `Furni\Exceptions\FurniException`, so one `catch`
covers them all:

```php
try {
    $item = $client->hotel($hotel)->furni()->get($classname);
} catch (NotFoundException) {
    // 404: show your not-found page
} catch (RateLimitExceededException $e) {
    // 429: too many requests for now. $e->retryAfter() says for how long, when known.
} catch (QuotaExceededException) {
    // 429: a resource quota is full (stored composed rooms): waiting does not help, deleting does
} catch (TemporarilyUnavailableException $e) {
    // 503: Furni.info is down or in maintenance. $e->retryAfter(), when known.
} catch (FurniException $e) {
    // anything else: log $e->getMessage() (it includes Furni.info's request id) and show a friendly page
}
```

| Exception | When |
|---|---|
| `NotFoundException` | 404: no such item, bundle, recipe, line… |
| `BadRequestException` and its subclasses `InvalidParameterException`, `UnknownParameterException`, `InvalidCursorException` | 400: the server refused the request's parameters |
| `UnauthorizedException`, `ForbiddenException` (and `SuspendedException`, `SecretKeyRequiredException`, `ForbiddenOriginException`) | 401 / 403: the key is missing, invalid (a `sk_`/`pk_` prefix that disagrees with the key's stored exposure is a 401) or suspended; `secret-key-required`: a publishable key tried a write that needs a secret key; `forbidden-origin`: a publishable (`pk_`) key used from an Origin off its allow-list. Servers use `sk_` keys: the SDK never sets an Origin |
| `RateLimitExceededException`, `QuotaExceededException` | 429: a rate limit (see guide 7), or a full resource quota |
| `TemporarilyUnavailableException`, `ServerException` | 503 / 5xx |
| `TransportException` | no response at all: DNS, connection, TLS, timeout |
| `DeadlineExceededException` | the call's wall-time budget ran out (guide 7) |
| `UnexpectedResponseException` | a response the SDK cannot use (not JSON, a proxy's HTML page) |
| `MissingApiKeyException` | a keyed operation on a client without a key: thrown before any request |
| `DataUnavailableException` | the server answered, but served no data (see above) |
| `FanOutLimitException` | an enrichment would exceed the fan-out limit: thrown before any request |
| `RelationNotLoadedException`, `RelationNotApplicableException` | you read a relation you did not ask for, or one that cannot exist (a programming error) |

**Try again later.** The two time-based refusals, `RateLimitExceededException` and
`TemporarilyUnavailableException`, implement `RetryableException`, so one `catch` covers both:
`$e->retryAfter()` is the wait in seconds and `$e->retryAt()` the moment it ends, both null when the
server gave no advice. It says *when*, not *whether*: a `daily` or `upstream` limit can mean hours,
and waiting that long is your call. A full quota and a transport failure are not retryable this way.

```php
} catch (RetryableException $e) {
    $notice = $e->retryAt() === null ? 'Try again later.' : 'Try again after '.$e->retryAt()->format('H:i');
}
```

`FurniApiException` (the HTTP errors) also gives you `status()`, `slug()` (such as
`not-found`), `problem()` and `requestId()`. Quote the request id when you ask Furni.info for help.

Some input errors are caught before any request, with PHP's own `InvalidArgumentException`: an
undocumented sort or filter value, a figure item list the contract forbids. The message says what
is allowed.

## Partial results

By default, an enriched call fails if a relation fails. That way a page never silently misses
data. When a partly filled page is better than an error page, opt in:

```php
$item = $client->furni()->with(FurniData::Revisions, FurniData::Recipes)->allowPartial()->get('throne');

$item->relation(FurniData::Recipes)->state;   // RelationState::Unavailable if that request failed
```

An `Unavailable` relation says which of two things happened:

```php
$recipes = $item->relation(FurniData::Recipes);
if ($failure = $recipes->failure()) {               // the request failed
    $failure->exception;   // its class, e.g. TemporarilyUnavailableException::class
    $failure->status;      // 503, 429…; null for a transport failure
    $failure->requestId;   // quote it to Furni.info
} else {                                           // the server answered, without the data
    $recipes->availability()?->state;              // e.g. AvailabilityState::NotCollected
}
```

- **Busy, try later:** `failure()->exception` is `TemporarilyUnavailableException`,
  `RateLimitExceededException` or `TransportException`. The same request can succeed soon.
- **Not served:** `failure()` is null and `availability()` says why (`not_collected`,
  `not_covered`…). Asking again soon gives the same answer.

`failure()` keeps the exception's class name, not the exception itself, so the relation stays
serializable (cacheable with your page). Compare it with `is_a($failure->exception, …, true)`.

The root must still succeed. Local decisions (the fan-out limit, a missing key, the deadline)
still throw.

Next: [Caching and revalidation](06-caching.md).
