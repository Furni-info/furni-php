# 10. Optimization and concurrency

Most sites need nothing from this guide. Write ordinary, sequential code first. Measure it with
`execution()` (guide 9). Then, if a page is too slow or uses too much quota, look here.

There are two separate goals, with different tools:

| Goal | What helps | What does not |
|---|---|---|
| **Fewer requests, less quota** | caching, asking for less, deduplicated inputs, server embeds | concurrency |
| **Less waiting** | concurrency, for independent calls | nothing else changes the wall time of requests you must make |

## Making fewer requests

1. **Keep the cache warm and persistent.** On PHP-FPM, use a persistent store (`Cache::files()`,
   Redis through PSR-16), so a fresh answer is reused across pages (guide 6). Cache hits cost
   nothing.
2. **Ask for what the page shows.** Each `with()` on a list is up to one request per entry, and a
   paged relation is its pages. Check `plan()` for anything that runs on every page view.
3. **Use the semantic endpoint, not a loop.**
   - `furni()->item('throne')->names()->get()` is one request for every hotel's name, not nine
     hotel-context lookups.
   - `with(HotelData::Presence)` is one request (the server embeds it).
   - `findMany($classnames)` asks for each distinct item once.
4. **Deduplicate inputs yourself where the cache cannot.** Error answers and
   `meta()->quota()` are never cached, so `find()` on the same missing item in a loop is a request
   every time. The repeated-request warning (guide 9) finds such loops.
5. **Read the free picture.** `$client->rateLimits` is updated from every response and costs
   nothing. `meta()->quota()` is a request every time.
6. **Do bulk work in the background.** Stream the catalogue in a job, under
   `Profile::background()`, and serve pages from your own storage.

Each cost you see is reported by the server per response. `estimatedCost()` gives a range, never a
promise.

## Waiting less: `concurrently()`

When a page needs several things that don't depend on each other, they can wait for the network
together:

Executed in CI: `examples/guides/concurrency.php`.

```php
[$health, $hotels, $throne] = $client->concurrently(
    fn() => $client->meta()->health()->get(),
    fn() => $client->hotels()->list(),
    fn() => $client->hotel(Hotel::NL)->furni()->get('throne'),
);
```

- Each task is ordinary SDK code. The results come back in the order you gave, however the
  requests complete.
- Requests from all tasks share one connection pool, with at most `maxInFlight` (6 by default,
  set on the profile) in flight.
- Retry waits and pacing never block the other tasks.
- **Fail-fast.** The first task that throws stops the batch, and that exception is rethrown.
  Requests already answered are fully processed and accounted. Nothing new is started. Tasks that
  were only waiting are abandoned (their `finally` blocks run). The client stays usable.
- The batch's `execution()` accounts for every request of every task.

**Sections that may fail on their own: `concurrentlySettled()`.** A page that shows a notice when
one section is unavailable, rather than failing whole, does not need a try/catch per task. Each
task's Furni.info error becomes its result, and the other tasks finish:

```php
[$heads, $book] = $client->concurrentlySettled(
    fn() => $nl->furni()->item('throne')->market()->get(),
    fn() => $nl->furni()->item('throne')->market()->offers()->get(),
);
if ($book instanceof FurniException) { /* this section's notice */ }
```

Only `FurniException`s are collected. Any other exception is a bug and fails fast, as above.

**Concurrency reduces waiting, not quota.** Three independent calls are three requests, costing
what three requests cost, whether they run one after another or together. The example's test
checks exactly that: the same requests either way. The only saving is that the page waits roughly
as long as the slowest of them, not the sum.

**Dependencies stay sequential.** If a call needs another's result (search first, then fetch the
best match), write it in order:

```php
$com = $client->hotel(Hotel::COM)->furni();
$best = $com->search('angel')->first();
$item = $best === null ? null : $com->get($best);
```

`concurrently()` cannot run a call whose input does not exist yet.

**You often get concurrency for free.** Enrichment (`with()`), `getMany()`/`findMany()` and paged
relations already run their requests concurrently inside one call. You don't need
`concurrently()` for them.

**Coalescing.** When two concurrent tasks make the *same* request at the same moment, only one is
sent, and both get the answer (`execution()->coalesced`). It happens only while the first is in
flight, and only for compatible requests: the same cache mode, profile and deadline window. It is
never done for `private, no-store` data such as the quota.

## Advanced: what to know about the machinery

- **Custom transports run in batch mode.**
  - With the default Guzzle transport, each task resumes as soon as its own response arrives.
  - A custom `Transport` that does not implement `Furni\Http\AsyncTransport` still works, in
    batches: requests go out together, and tasks resume when the whole batch has completed.
  - So under a custom transport, a fast task can wait for a slow neighbour, and can finish after
    its own wall budget.
- **Two connection pools.** The Guzzle transport uses one client for sequential requests and a
  second one (its own curl multi handle) for concurrent work. Connections are reused within each,
  not across them.
- **No in-flight cancellation.** Fail-fast stops new work, but a request already on the wire
  completes. It is processed, cached, counted and charged like any other. Nothing can un-send it.
- **Pacing.** Before a burst of keyed requests, the SDK checks the estimated burst budget and may
  hold some back briefly. The hold lasts up to 2 s per call under the interactive profile, and as
  long as needed under the background one. Keyless requests are never paced.

Next: [Laravel](11-laravel.md).
