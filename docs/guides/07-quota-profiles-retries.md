# 7. Quota, profiles and retries

## Requests and cost are different numbers

Every request counts against your key's budget by its **cost**, which the server reports in each
response (`X-RateLimit-Cost`). Costs are server policy and can change, so this guide quotes none.
Read them:

```php
$item = $client->furni()->get('throne');
$item->response()->cost();          // this response's cost; null when the server did not say
$item->execution()->cost;           // everything this call dispatched, summed
$item->execution()->network;        // how many requests it sent (retries and 304s included)
```

- **Keyless operations** (health, changelog, coverage, figures) cost nothing and never send your key.
- **A cache hit costs nothing.** No request was made.
- **A 304 revalidation is charged.** It is a request; it only saves the body.
- **Several requests can cost more or less than their count.** An embed such as
  `?include=presence` may cost more than a plain request, and some operations cost 0.

## Your budget

```php
$client->rateLimits->layer('burst')?->remaining;   // the last observed burst budget: no request
$client->rateLimits->isDegraded();                 // the rate-limit headers looked unreliable

$quota = $client->meta()->quota()->get();          // the authoritative picture: one request, never cached
$quota->usageToday->requests;
$quota->usageToday->cost;
$quota->resetsAt;
```

`$client->rateLimits` is updated from every response, and reading it is free. `quota()` asks the
server every time (it may not be cached), so don't call it on every page.

## Profiles: how long the SDK may wait

A visitor waiting for a page and a nightly job have different patience. A **profile** says how long
the SDK may wait, never how much it may do. There are two:

| | `Profile::interactive()` (the default, everywhere) | `Profile::background()` (ask for it) |
|---|---|---|
| Connection failures | 1 retry, after a short jittered back-off | 3 retries, exponential back-off |
| 429 `burst`/`ip` | waits only if `Retry-After` ≤ 1 s, once | honours `Retry-After` up to 60 s per wait |
| 429 `daily`/`upstream`, quota exceeded | never waits: throws | never waits: throws |
| 503 temporarily unavailable | never waits: throws | honours `Retry-After` up to 300 s, twice |
| Pacing before a burst of requests | waits up to 2 s in total | waits as long as the budget needs |
| Wall-time budget per call | 10 s | none |
| Timeouts (connect / request) | 3 s / 10 s | 5 s / 30 s |

These numbers are provisional, and will be tuned before 1.0.

```php
$client = Furni::client($key);                                      // interactive
$worker = $client->withProfile(Profile::background());             // the same client, patient
$client = Furni::client($key, profile: Profile::background());     // a whole worker process
```

`Profile::auto()` is an explicit convenience: background under the CLI, interactive otherwise. It is
never the default: a CLI script may be a deploy command someone is watching.

## Retries

The SDK retries only what a retry can fix, and only within the profile:
- connection failures, and 502 or 504 from a gateway;
- 429 bursts;
- 503 with a `Retry-After`.

Every operation is a read, so a retry repeats no side effect. Each retry is a real request,
and it is counted and charged: `execution()->retries` and `->network` show it.

### Retries off for one call

A page that would rather show a notice at once than wait for a retry uses a stricter profile for
that call only. `with()` copies a profile with some limits changed; `withProfile()` applies it to
one context, and everything built from that context:

```php
$noRetries = Profile::interactive()->with(transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);
$client->withProfile($noRetries)->hotel(Hotel::NL)->users()->item($id)->friends()->page();   // one attempt
$client->hotel(Hotel::NL)->users()->item($id)->get();                                       // the default profile still
```

`with()` also tunes the waits (`rateLimitMaxWait`, `unavailableMaxWait`), the timeouts and the wall
budget (`wallBudget`). The client and its other contexts are unchanged.

When the budget runs out mid-retry, the last answer is raised: `RateLimitExceededException` or
`TemporarilyUnavailableException` (with `retryAfter()`), `TransportException`, or
`DeadlineExceededException` when the wall budget itself is spent. The SDK never sleeps for minutes
on your behalf, not even in the background profile: a daily limit or quota exceeded is your
decision to handle.

Next: [Testing your application](08-testing-with-mocktransport.md).
