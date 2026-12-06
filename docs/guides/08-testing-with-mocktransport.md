# 8. Testing your application

Your tests should never call Furni.info. Give the client a **transport** that answers from files or
code, and your application code stays exactly as it is.

The code below is executed in CI: `tests/DX/TestingGuideTest.php`.

## Write code that receives the client

```php
function furniPage(Client $client, string $classname): string
{
    try {
        $item = $client->hotel(Hotel::NL)->furni()->find($classname);
    } catch (TemporarilyUnavailableException) {
        return 'Furni.info is resting, try again soon.';
    }

    return $item === null ? 'No such furni.' : "{$item->name} ({$item->classname})";
}
```

In production it gets `Furni::client($key)`; in tests, a client on a fake transport. Frameworks do
this with their container (guide 11).

## Answers from fixture files

```php
use Furni\Testing\MockTransport;

$transport = MockTransport::fixtures(__DIR__.'/fixtures');
$client = Furni::client('test-key', transport: $transport);

furniPage($client, 'throne');   // answered by fixtures/furni.throne@hotel=nl.json
furniPage($client, 'nope');     // no such file: a 404, so "No such furni."
```

How requests map to files:
- **Path.** Without `/v1`, with dots for slashes: `GET /v1/furni/throne?hotel=nl` is
  `furni.throne@hotel=nl.json`, falling back to `furni.throne.json`.
- **Query.** The part after `@` is the query in the order the SDK sends it (alphabetical,
  decoded).
- **Content.** A file holding a Furni.info envelope (`{"data": …, "meta": …}`) is served as a 200.
  A file shaped `{"status": 404, "headers": {…}, "body": {…}}` is served as written.
- **Revalidation.** A request whose `If-None-Match` matches the file's `ETag` gets a 304, like the
  real server.

Save real responses as fixtures once, then your tests run offline and deterministically.

## Scripted answers and errors

```php
use Furni\Testing\MockResponse;

$transport = new MockTransport();
$transport->push(MockResponse::problem(503, 'temporarily-unavailable', 'Maintenance.'));   // answered in order

$transport = new MockTransport(fn(Request $request) => str_contains($request->url, '/furni/throne')
    ? MockResponse::json(200, $savedBody)
    : MockResponse::problem(404, 'not-found', 'Not here.'));
```

A server that does not answer at all (refused, reset, timed out) is `MockResponse::noResponse()`:
the request fails with `TransportException`, which the SDK retries within the profile, so queue one
per attempt you expect (the interactive profile makes two):

```php
$transport->push(MockResponse::noResponse('Connection refused'), MockResponse::noResponse('Connection refused'));
```

`MockResponse::envelope($data, $meta)` builds a success envelope. `MockResponse::problem($status,
$slug, $detail)` builds a Furni.info problem answer, which becomes the matching exception.

## Asserting what was sent

```php
$transport->sent();                           // every request, in order
$transport->sentCount();
$transport->sentFor('furni.show');            // the requests for one operation
MockTransport::queryOf($request);             // ['hotel' => 'nl']
```

Asserting request counts is a good way to keep a page efficient. A test fails when someone adds an
enrichment that costs 15 requests. `$result->execution()` gives the same numbers, from the
result's point of view.

## Time without waiting

```php
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;

$clock = new FakeClock();
$client = Furni::client('test-key', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock));

$clock->advance(3601);   // past max-age: the next lookup revalidates with the stored ETag
```

With a fake clock and sleeper, retries, back-offs, cache expiry and wall budgets run instantly and
deterministically.

A slow server, without sleeping: `withLatency()` advances the fake clock on every request, or only
on those whose URL contains a string, so one section of a page can be slow:

```php
$transport = UserFixtures::transport()->withLatency($clock, 2.5, urlContains: '/friends');
```

The slow request then shows in `execution()->durationMs`, and runs into a wall budget exactly as it
would against a slow server.

## Feeds

A feed follower (guide 15) reads a head and batches like any other request, so `MockTransport`
answers it too. `Testing\FeedServer` is a scriptable feed on it: publish batches, then hide one (a
`404` not visible yet), withdraw it, expire it past retention, or start a new generation; it serves
the keyed logs the follower recovers from as well. Pass a `FakeClock` and a `FakeSleeper` and the
polling never sleeps (guide 15, "Testing").

Next: [Diagnostics and logging](09-diagnostics-and-logging.md).
