# 2. Hotels and the resource families

## Hotel context

Habbo runs nine hotels: `nl`, `com`, `de`, `es`, `fr`, `fi`, `it`, `br` and `tr`. Choose one once,
and everything built from it inherits it:

```php
use Furni\Hotel;

$nl = $client->hotel(Hotel::NL);     // or $client->hotel('nl')

$nl->furni()->get('throne');         // names in Dutch
$nl->bundles()->get('rotating_roomdeal10');
```

`$client` itself is the **canonical context**: it means "no hotel", never "every hotel". There is
no per-call `hotel:` argument, and `'all'` is not a hotel.

A hotel context does **not** mean the same thing everywhere. The SDK applies it exactly where the
API's contract declares a hotel parameter, with exactly that parameter's meaning:

| What `hotel` does | Where |
|---|---|
| Localizes names **and filters** to the items the hotel carries | the furni catalogue (`furni()->page()`, `stream()`, …) and the clothing list |
| Localizes names and text | furni detail, search (and ranks by that hotel's names), recipe, loot and bundle contexts, and bundle, clothing, crackable and recipe detail and lists, figures |
| Filters counts | furni `lines()`, `categories()` |
| Adds a valuation on that hotel | bundle, recipe and crackable detail and lists, a furni's recipes |
| Is required | `furni()->resolve($id)`: a numeric furni id only means something on one hotel |
| Is ignored | furni `names()` (it returns every hotel), `revisions()`, clothing `parts()`, `hotels()`, `meta()` |

The first row is the one to remember. `$nl->furni()->page()` is **NL's catalogue**, not the whole
catalogue with Dutch names. Items NL does not carry are left out.

On `upcoming()` and `line(…)`, the contract says `hotel` only localizes, and the SDK documents it
that way. The deployed API has been seen to filter there as well, so the two behaviours differ. Don't
build on either.

Several values are **observed on NL** whichever hotel you choose: shop presence, bundle contents and
prices, and crackable packs. A hotel context localizes their names; it does not make them that
hotel's observations. The result's `meta()->coverage` says which hotels a dataset covers.

To list the hotels (a picker, a table), loop over `Hotel::known()`: the nine real ones. `Hotel::cases()`
also returns `Hotel::Unrecognized`, which stands for a hotel code a newer API reports and is never valid
input, so a loop over it ends with a blank entry. Every response-side enum has the same `known()`. **Since 1.0.0-beta.3.**

```php
foreach (Hotel::known() as $hotel) {
    echo $hotel->value, ' ', $hotel->name, PHP_EOL;     // nl NL, com COM, …
}
```

## The families

| Entry point | What it is | Common terminals |
|---|---|---|
| `$client->meta()` | platform status: `health()`, `quota()`, `changelog()` | `get()`, `page()`, `stream()` |
| `$client->hotels()` | the nine hotels (optionally `with(HotelData::Presence, …Population, …Activity, …Market)`), or one card (guide 14) | `list()`, `get($hotel)` |
| `$client->hotel(…)->presence()` | online now, and the presence series (hotel contexts only; guide 14) | `get()`, `history()->page()` |
| `$client->coverage()` | which datasets are collected on which hotels | `list()` |
| `$client->furni()` | the furni catalogue | `page()`, `stream()`, `take(n)->list()`, `search()`, `get()`, `find()`, `getMany()` |
| `->furni()->item($cn)` | one furni's sub-resources: `names()`, `revisions()`, `revision($n)`, `recipes()`, `loot()`, `bundles()` | `get()` |
| `->furni()->lines()`, `line($line)`, `categories()`, `upcoming()`, `resolve($id)` | catalogue reference data | `page()`, `list()`, `get()` |
| `$client->clothing()` | wearables, and `parts()` (the figure part types) | `page()`, `get()`, `find()` |
| `$client->bundles()` | room bundles | `page()`, `get()`, `find()` |
| `$client->recipes()` | the crafting graph: `get($output)`, `tables()`, `table($cn)` | `page()`, `get()` |
| `$client->crackables()` | crackable containers and their loot | `page()`, `get()` |
| `$client->figures()` | `encode($items)` and `decode($figure)` (keyless) | returns the result directly |
| `$client->hotel(…)->market()` | the hotel's market: `prices()`, `offers()`, `ltd()` (hotel contexts only; guide 12) | `page()`, `stream()`, `watch()`, `snapshot()` |
| `->furni()->item($cn)->market()` | one item's heads per hotel, and on a hotel context its `offers()` and `serials()` | `get()` |
| `$client->hotel(…)->users()` | `resolve($name)`, `item($habboId)`: the profile, presence, outfit, wardrobe, badges, achievements, friends, groups, rooms (hotel contexts only; guide 13) | `get()`, `find()`, `page()`, `stream()` |
| `$client->hotel(…)->groups()`, `rooms()` | `resolve()`, `get()`, `item($id)->members()` / `->ratings()` (guide 13) | `get()`, `find()`, `page()` |
| `$client->hotel(…)->achievements()` | the hotel's achievement catalogue, `get($id)` (guide 13) | `page()`, `get()` |
| `->users()`, `->groups()`, `->rooms()` `->search($q)` | bounded, ranked search in the server's order (guide 13) | `list()`, `first()` |
| `$client->hotel(…)->shop()` | NL's catalogue: `pages()`, `page($id)`, `offers()`, `limited()`, `history($cn)` (guide 16) | `get()`, `page()`, `stream()` |
| `->users()->item($id)->timeline()`, `names()`, `sessions()`… | a user's histories; also a group's member events, a room's names and owners (guide 15) | `page()`, `stream()`, `watch()` |
| `$client->hotel(…)->activity()` | the hotel's activity ticker over public profiles (guide 15) | `page()` |

Getting a family (`$client->furni()`) makes no request. The terminals are the same everywhere, so
what you learn on one family applies to the others. Guides 3 and 4 cover them.

`get()`, `page()` and `list()` answers carry `meta()` (freshness, availability, coverage); a list's
`first()` returns the bare row without it, so use `take(1)->list()` when you need the meta too.

## Honest values

The SDK passes on what Furni.info knows, and nothing more:

- **Unknown is `null`.** An unknown price, probability, release year or colour is `null`, never `0`.
- **Observation times are observations.** A release "first seen" date is when Furni.info first
  saw the item, not when Habbo published it. Timings carry `earliest` and `latest` bounds.
- **Incomplete valuations are lower bounds.** A bundle or crackable value with `complete: false`
  left out items without a price. Say "at least", and never add unknown prices up as zero.
- **Counts mean what they say.** A bundle's `furniCount` counts different items. Each item's
  `quantity` says how many copies. Show both, not one sum.

## Lists are not arrays

A list or page the SDK returns (`ResultList`, `Page`) is iterable and countable, but it is **not an
array**: `$list[0]` throws a `LogicException` that names the alternatives.

```php
$first = $list->first();     // the first item, or null when the list is empty
foreach ($list as $item) {}  // walk it
count($list);                // how many
$list->toArray()[2];         // a position, when you really need one
```

`last()` is the final item, or null, the same way. **Since 1.0.0-beta.3.** A model's list properties (`$item->parts`, `$page->items`
where a model has one) are plain PHP arrays on a `readonly` object: read them and `foreach` them, but
assigning to a property, or to an element of it, is an error; copy the array first (`$parts = $item->parts;`)
if you want to change one.

This is on purpose: a list also carries `meta()`, `response()` and `execution()`, and indexing a
possibly empty list is how "no results" turns into a crash.

Next: [Search, exact lookups and enrichment](03-search-lookups-enrichment.md).
