# 17. Badges, wear and leaderboards

Badges with their counts and rarity and the public players seen holding them; how widely clothing
is owned and worn; and the hotel's leaderboards. Every count here is over a subset Furni.info
observes, and the page has to say which.

Executed in CI: `examples/guides/badges.php` and `examples/guides/wear.php`.

```php
$client->badges()->filter(q: 'login', achievement: true)->sortBy(BadgeSort::Name)->page();  // every code, no counts
$client->badges()->get('ACH_Login1');                                                       // BadgeDetail, no facet

$nl = $client->hotel(Hotel::NL);
$nl->badges()->filter(rarity: RarityTier::Legendary)->sortBy(HotelBadgeSort::OfficialOwners)->page();  // with ->facet
$nl->badges()->changedSince($watermark)->stream();                // badges changed since your last sync
$nl->badges()->get('TBU01');                                      // BadgeDetail: ->summary->facet (no groups)
$nl->badges()->item('ACH_Login1')->owners()->sortBy(BadgeOwnerSort::Random)->take(20)->list();
```

## Counts and rarity need a hotel

`$client->badges()` lists every code with its art and the hotels it exists on; each row's `facet`
is null. Counts, rarity and their filters and sorts belong to one hotel, so they exist on
`$client->hotel(…)->badges()` only: `filter(rarity:)` and `HotelBadgeSort::OfficialOwners`,
`Earners30d` and `FirstSeen` are not on the client's builder at all, and PHPStan says so.

A sort enum has an ascending case and, mostly, a descending twin named with `Desc` (`OfficialOwners` and
`OfficialOwnersDesc`; the wire value of a descending one starts with `-`). Ascending by itself is the
default: `HotelBadgeSort::OfficialOwners` lists the rarest first (fewest holders), `FirstSeen` the oldest
first sighting first, a badge without a count last. For the most owners, or the newest first, pick the
`Desc` case (`OfficialOwnersDesc`, `FirstSeenDesc`, `Earners30dDesc`). The same holds for every sort
enum, `FurniSort::ReleaseDesc` included: read the cases in the method reference's enum list.

## Three counts, three meanings

A badge's `facet` on a hotel carries three different numbers. Keep them apart on the page:

- `officialOwnerCount`: Habbo's own number of holders, rechecked every 7–30 days (its own
  `facet->freshness`). `rarityTier` is stamped from it. Both are null when it was never fetched:
  "not counted yet", never 0.
- `observed->ownerCount` and `earners30d`: what Furni.info saw among the players whose full badge
  set it has collected, a small subset of the hotel (`meta()->population`). Never present them as
  hotel totals.
- `observed->firstSeenAt`: the first player we saw holding it, not its release.

```php
$facet = $badge->facet;
echo $facet?->officialOwnerCount === null ? 'Not counted by Habbo yet' : number_format($facet->officialOwnerCount).' holders';
echo ', '.number_format($facet->observed->ownerCount ?? 0).' seen among the players we have collected';
```

## Not on this hotel, and missing art

A code that does not exist on the hotel you ask about is still answered: `get()` gives a
`BadgeDetail` whose `summary->facet` is null, and `meta()->availability->group('facet')` says
`badge-not-on-hotel`. `summary->hotels` lists where it does exist.

While Furni.info holds no mirror of the badge art, every `image` is null and the group `image` is
`not_collected` (`badge-art-not-mirrored`). An `image` with `state: Missing` is a code Habbo
published without art. **Since 1.0.0-beta.3**: every badge reference (`Ref::$image`: user badges, selected badges,
achievement levels, bundle releases) carries the same `state` and `format`, null on other kinds of reference.

## Owners are a sample

`item($code)->owners()` is a bounded sample (at most 50) of the **public** players whose badge
sets were collected, ordered by our first sighting, which mostly reflects when each player was
first collected, not when they earned it. `meta()->population` has `size` (returned) and `of` (all
public holders we have seen). Word it as a sample: "20 of 1,834 public holders we've seen", never
"the owners". `BadgeOwnerSort::Random` is a fixed shuffle that repeats until the freshness window
moves, so caches and 304s hold.

A `timing->earliest` of null means the badge was already there at that player's first
collection: nothing is known about when it was earned. Nobody observed is `KnownEmpty`
(`no-observed-owners`). A badge the hotel lacks has no sample at all: `list()` throws
`DataUnavailableException` with `badge-not-on-hotel`, never an empty "nobody has it".

```php
try {
    $owners = $nl->badges()->item($code)->owners()->take(20)->list();
} catch (DataUnavailableException $e) {
    $reason = $e->availability()?->reasonCode;   // AvailabilityReason::BadgeNotOnHotel
}
```

## Wear statistics need a hotel

```php
$item = $nl->clothing()->item('clothing_harajukuhair');      // no request
$item->popularity()->get()->popularity;                       // owners, wearers, rank of `of`, label, trend
$item->colors()->take(5)->get()->colorways;                   // the worn colourways, most worn first
$item->wearers()->sortBy(WearerSort::Random)->take(20)->list(); // a sample of public wearers
$nl->clothing()->popular()->filter(part: 'hr', metric: PopularityMetric::Owners)->page();
```

`item()` and `popular()` exist on `$client->hotel(…)->clothing()` only: every statistic belongs to
a hotel.

- **`ownerCount` is the Habbos ever seen owning it**: distinct players across all of the item's
  sets, including some who have since sold or deleted it. Never add up sets, and never call it
  "owners now".
- **`wearerCount` uses each player's last observed figure**, which for rarely seen players can be
  months old: "seen wearing it", not "wearing it now".
- Both are counted over the **tracked** players (`meta()->population`, `tracked_users`), and so
  are `ownerShare` and `oneIn`: "one in 90 tracked players", not "one in 90 players".
- `label` (`VeryNiche` … `WildlyPopular`) is the server's word for that share; use it as given.
- An item nobody was seen wearing has no popularity block or colourways: `get()` throws
  `DataUnavailableException` with `KnownEmpty` (`never-observed-worn`), and `colors()` does the same
  with `not-colorable` for an item of one colour. Its wearer sample is an empty `KnownEmpty` list.
- Wearers are a sample of public profiles, worded as one, as for badge owners.

## Leaderboards rank a subset

```php
$nl->leaderboards()->get(Board::BadgeCollectors)->page();     // Page<LeaderboardEntry>
$nl->leaderboards()->mostWornClothing(part: 'hr')->stream();  // the only board with a part filter
```

Each board ranks what Furni.info observes, and `meta()->population` names it: `badge-collectors`
and `levels` rank only the public players whose full profile was collected, a small fraction of the
hotel, so a top rank means "highest among those", never "the hotel's top"; rooms and groups are the
discovered ones; clothing counts tracked wearers. Each entry's `asOf` is when its own `value` was
observed. `subject` is a `Ref` (`User`, `Badge`, `Room`, `Group`, or `Clothing` for an item), and
`valueLabel` names the value (`badges`, `level`, `rating`, `members`, `wearers`,
`official_owner_count`). An empty board is `KnownEmpty` (`board-empty`); a board name the server
does not know is a `NotFoundException`.

## Testing badge, wear and leaderboard pages

`Furni\Testing\BadgeFixtures` answers every case above on every hotel: facets with and without an
official count, the filters and sorts, a second page, `no-match`, missing art, a group badge, a
badge off its hotels, an owner sample in two orders, `no-observed-owners` and unknown codes.

```php
$client = Furni::client('test-key', transport: BadgeFixtures::transport());
$client = Furni::client('test-key', transport: BadgeFixtures::transport(art: false));
```

`Furni\Testing\StatsFixtures` does the same for wear and leaderboards: an item with and without
a trend, one never worn and one not colourable, colourways, a wearer sample in two orders, the
popular list by part and metric with every label, and all six boards on any hotel (one empty, a
second page, an unknown board's 404).

```php
$client = Furni::client('test-key', transport: StatsFixtures::transport());
```

Back to the [guide index](README.md).
