# 4. Pagination and streaming

Lists (the catalogue, clothing, bundles, recipes, crackables, the changelog) come in three
shapes. Pick the one that matches what you are building.

Executed in CI: `examples/guides/pagination.php`.

## A page, for a web page with "Next"

```php
$query = $client->hotel(Hotel::NL)->furni()->filter(line: 'rare')->sortBy(FurniSort::ReleaseDesc);
$page = $query->page(limit: 48);

foreach ($page as $entry) { /* … */ }
$page->total;        // entries matching the filters, when the server knows it cheaply (else null)
$page->nextCursor;   // null on the last page

$next = $query->page(limit: 48, cursor: $page->nextCursor);   // the same query, the next page
```

- **One request per page.** Without `limit`, the server's default page size applies.
- **A cursor is opaque.** Pass back exactly what you received, with the **same** filters and sort.
  A cursor used with a different query is rejected (`InvalidCursorException`). Never build one.

## A bounded list: "the first n"

```php
$top = $client->furni()->sortBy(FurniSort::ReleaseDesc)->take(10)->list();
```

`FurniSort::FirstSeen` / `FirstSeenDesc` order the catalogue by when each entry was first observed (items with no first
observation last), and every row of that list carries `$entry->observations`: `firstSeenAt`, `earliestKnownAt` and
`earliestKnownPrecision` (`Observed`, or `ArchiveCapture` when an archive saw the item before Furni.info did), all null
together when neither is held. `earliestKnownAt` says the item **existed by** then: it is not a release date, and it
can move earlier, never later. The same two fields are on an item's detail (`$item->detail->observations`).
**Since 1.0.0-beta.4.**

`take(n)->list()` makes the requests needed for `n` entries, and no more. A bounded query has no
`page()`: you asked for a count, not a page.

## A stream: everything, lazily

```php
$stream = $client->furni()->filter(changedSince: $lastSync)->stream();

foreach ($stream as $entry) {
    // pages are fetched as you iterate, at the maximum page size
    if ($enough) {
        break;                       // stops fetching: no further page is requested
    }
}
$stream->execution()->requests;      // how many pages it took
```

- **Lazy.** The first page is fetched when iteration starts, the next one when you reach the end
  of the current one.
- **Single-use.** Iterating a stream a second time throws `StreamConsumedException`. Call
  `stream()` again for a fresh walk.
- **For background work.** A full catalogue walk is many requests. Run it in a job, under the
  background profile (guide 7), not while a visitor waits.

## Following catalogue changes: `watch()`

A nightly job does not need to re-walk the whole catalogue. Poll its changes and keep the
watermark between runs:

```php
$delta = $client->hotel(Hotel::NL)->furni()->watch($stored === null ? null : Watermark::fromString($stored))->poll();
foreach ($delta as $entry) {
    $index[$entry->classname] = $entry->summary;   // upsert: the overlap repeats entries
}
$stored = $delta->watermark->toString();
```

The watermark is the walk's oldest `meta.freshness.as_of` minus one catalogue refresh interval
(300 s), never your clock: an entry can become visible after its stamp, and the overlap is what
catches it. The market's `prices()->watch()` works the same way (guide 12).

## Paged relations

Some relations are themselves paged: an item's revision history, a crafting table's recipes,
bundle memberships. When you ask for one with `with()`, or call `get()` on it, the SDK loads **all
of its pages**, and each page counts towards the fan-out limit. An item with a long history
therefore costs more than one request. `plan()` says so before you run it.

```php
$history = $client->furni()->item('throne')->revisions()->get();   // every page
$first   = $client->furni()->item('throne')->revisions()->page(limit: 10);
```

Next: [Errors and missing data](05-errors-and-missing-data.md).
