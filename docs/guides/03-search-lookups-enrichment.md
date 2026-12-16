# 3. Search, exact lookups and enrichment

## Search: ranked and bounded

```php
$matches = $client->hotel(Hotel::COM)->furni()->search('angel')->list();

foreach ($matches as $match) {
    echo "{$match->name} ({$match->classname}), matched “{$match->matchedName}”\n";
}
$best = $client->hotel(Hotel::COM)->furni()->search('angel')->first();   // one result, or null
```

A search returns the best matches, ranked by the hotel's names. It is **bounded**: the server
default is 15 results, at most 25 with `take(25)`. It has no pages. To browse everything, use the
catalogue (guide 4) with `filter(nameContains: …)`.

On a hotel (`$client->hotel(Hotel::COM)->furni()->search(…)`), that hotel's own matches come first,
then items that match only on another hotel's name. So `score` is **not** monotonic down the list: a
match on another hotel's name can outscore a home match above it. `matchedHotel` says whose wording
matched (`Hotel::DE` for a German name), and is null when the classname matched. **Since 1.0.0-beta.3.** Ask for a larger
`take()` to see more of the other-hotel matches.

## Exact lookups: get, find, many

```php
$item = $client->furni()->get('throne');       // throws NotFoundException if there is no such furni
$item = $client->furni()->find('throne');      // null if there is no such furni

$items = $client->hotel(Hotel::NL)->furni()->findMany(['throne', 'hc_chr', 'no_such_furni']);
echo $items->get('hc_chr')?->name;             // null for a missing one
```

Use `get()` when the item must exist (a broken link is then an error). Use `find()` when absence is
a normal answer (a URL typed by a visitor). `getMany()` and `findMany()` look several items up in
one call: duplicates are requested once, and the lookups run concurrently.

## Enrichment: declare the data you need

The catalogue, search and lookups return an item's own data. Related data (its names on every
hotel, its revision history, recipes, bundles, loot) comes from other endpoints. You ask for it
with `with()`:

```php
use Furni\FurniData;

$item = $client->hotel(Hotel::NL)->furni()
    ->with(FurniData::Names, FurniData::Revisions, FurniData::Bundles)
    ->get('throne');

foreach ($item->names as $row) { /* every hotel's name */ }
echo count($item->revisions).' revisions';
echo $item->bundles->isEmpty() ? 'in no bundle' : "in {$item->bundles->bundleCount} bundles";
```

- **Nothing is fetched behind your back.** Reading `$item->revisions` without asking for it throws
  `RelationNotLoadedException`, which says what to add to `with()`. It never makes a hidden request.
- **Some relations cannot exist.** On an item that is not clothing, `FurniData::Clothing` is
  `NotApplicable`: the SDK knows from the contract, and makes no request for it.
- **Each relation is its own response**, with its own `meta()` (freshness, availability) and
  `response()`.
- **The state is inspectable without exceptions**:

  ```php
  $relation = $item->relation(FurniData::Revisions);
  $relation->state;          // RelationState::Loaded | NotRequested | NotApplicable | Unavailable
  $relation->isLoaded();     // the same as state === Loaded
  $relation->valueOrNull();  // you choose to treat "not there" as null
  $relation->reason();       // NotApplicable or Unavailable: why, in words
  $relation->availability(); // Unavailable: what the server stated (not_collected, its reason…), if it stated anything
  ```

  "Empty" is not a state: a loaded relation with nothing in it is `Loaded`, and its value says so
  (`$item->bundles->isEmpty()`). `Unavailable` means the data is not there to show, never that
  there is none.

## What enrichment costs

`with()` on a list asks for the relation **for every entry**. Fifteen search results with
`FurniData::Revisions` is 1 search plus up to 15 revision requests. The SDK:
- asks for each distinct item only once;
- serves fresh cache hits without a request;
- runs the relation requests concurrently;
- enforces a **fan-out limit** (100 relation requests per call by default). A plan whose known
  fan-out exceeds it throws `FanOutLimitException` before anything is sent. Continuation pages
  discovered later are checked as they appear.

Enrich what the page shows, not everything it might show. `plan()` and `estimatedCost()` (guide 9)
tell you what a query can cost before you run it.

Other families have their own relations: `ClothingData`, `BundleData`, `RecipeData`,
`CrackableData` and `HotelData`. Every `HotelData` case (`Presence`, `Population`, `Activity`,
`Market`) is served by the server in the same request (`?include=presence,market`…), so any
combination costs one request, not nine. When a group is collected on some hotels only, the others
carry it as `null` and the relation is `Unavailable`, with the group's reason
(`meta()->availability->group('market')`, `complete` false).

## One call for a search box, badge search and similar items

**Since 1.0.0-beta.2.** Everything in this section, and `SearchFixtures`, is missing from
`1.0.0-beta.1`: there `search()` on a hotel, `badges()->search()` and `similar()` are undefined methods.

`$nl->search($q)` asks for the best few users, groups, rooms, furni and badges on one hotel in one
request (cost 1 to 3), grouped by kind. There is no ranking across kinds: show the sections side by side.

```php
use Furni\Enums\SearchKind;

$result = $nl->search('ana')->types(SearchKind::Users, SearchKind::Furni)->take(3)->get();

foreach ($result->users?->items ?? [] as $hit) { /* UserSearchHit */ }
$result->furni?->hasMore;        // more than 3 matched; searchUrl is that kind's own search for more
$result->unavailable();          // kinds that failed or ran out of time: the call still succeeded
```

A section is null when the kind was not requested **or** could not be served; `unavailable()` tells
them apart, and `meta()->availability->group('rooms')` says why. A section with no matches is a
section with no items, never null. Only when every requested kind fails is the call a
`TemporarilyUnavailableException`. Text is 2 to 80 characters; `take()` is 1 to 10 per kind.

`$client->badges()->search($q)` (or `$nl->badges()->search($q)`, which names badges in that hotel's
language) finds badges by any hotel's name or by code, 1 to 25 hits, in the server's order:
`take()`, `list()`, `first()`. `matchedOn` and `matchedName` say what matched and `matchedHotel` whose wording.

`$nl->furni()->item('throne')->similar()` lists items that resemble one by line, category, price band
and co-listing (1 to 25, default 10), each with its `reasons`. On a hotel context each row carries its
`price` there.

### Testing it

`Furni\Testing\SearchFixtures` answers all three for tests, on every hotel. The text picks the case:
an ordinary text fills every requested kind; `SearchFixtures::NO_MATCH` finds nothing;
`SearchFixtures::ONE_KIND_TIMES_OUT` times the rooms section out (`unavailable()` is
`[SearchKind::Rooms]`); `SearchFixtures::ALL_KINDS_FAIL` is the 503.

```php
$nl = Furni::client('test-key', transport: SearchFixtures::transport())->hotel(Hotel::NL);
$nl->search(SearchFixtures::ONE_KIND_TIMES_OUT)->get()->unavailable();   // [SearchKind::Rooms]
```

Next: [Pagination and streaming](04-pagination-and-streaming.md).
