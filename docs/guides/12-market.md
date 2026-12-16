# 12. The live market

Price heads, the open offer book, LTD serials, and following changes. Every market value is for
exactly one hotel: each hotel is its own economy, so the market lives on a hotel context.

Executed in CI: `examples/guides/market.php`.

```php
$market = $client->hotel(Hotel::NL)->market();
$market->prices();    // every item's price head, with its state
$market->offers();    // the open book as of the latest sweep (about every seven minutes)
$market->ltd();       // the LTD registry: serials seen, and what is open now
$market->events();    // the market log: price and offer-count changes, listings appearing and vanishing
$market->movers();    // the biggest price movers over a window

$throne = $client->furni()->item('throne')->market();
$throne->get();                                        // a head per hotel it was ever priced on
$client->hotel(Hotel::NL)->furni()->item('throne')->market()->offers()->get();   // its NL book
```

## A price head says what it means: switch on `state`

```php
$label = match ($head->state) {
    PriceState::Priced   => "{$head->currentPrice} credits",
    PriceState::NoOffers => 'No offers',                         // confirmed: openOffers is 0
    PriceState::Unknown  => 'Stock unknown',                     // Habbo reported nothing: never 0
    PriceState::Expired  => 'Last seen '.$head->freshness->asOf->format('j M'),
    default              => 'Unavailable',                       // a state this SDK does not know
};
```

- **Never test `currentPrice === null` alone.** Three of the four states have no price, and they
  mean different things. An unknown stock is not zero and not "no offers".
- `freshness->asOf` is the head's last **stamped** observation, not proof it was checked since.
  An expired head keeps its old stamp, and its last values are not served.
- `soldCount` is always null: there is no truthful intraday sales figure.
- `meta()->availability` is `stale` (`price-head-stale`) when the hotel's newest stamp is more
  than five minutes old. That describes the hotel's data, not one row; the rows are still served.

## The book has two kinds of entry

```php
foreach ($market->offers()->page(limit: 50) as $entry) {
    if ($entry instanceof GroupEntry) {        // an ordinary item variant: its cheapest listing
        $entry->price; $entry->representative->offerId;
        $entry->countIsCurrent() ? $entry->offerCount : null;   // never sum a historical count
    } elseif ($entry instanceof ListingEntry) { // one limited-edition copy
        $entry->serial; $entry->serialOf; $entry->price;
    }
}
```

- A group has no lifetime and no `gaps`: Habbo only shows the cheapest listing and a count. Its
  representative can change without the group changing. Key your own state on `id`
  (`variantId`), never on `representative->offerId`.
- `filter(ltd: true)` gives listings only, `filter(ltd: false)` groups only.
- **Grouped entries are not collected everywhere yet.** Until they are, `filter(ltd: false)` and
  an ordinary item's book answer `not_collected`. The SDK throws `DataUnavailableException`, with
  `availability()->reasonCode === AvailabilityReason::GroupedEntriesNotCollected`. An unfiltered
  book still serves the listings, and says the groups are missing:
  `meta()->availability->complete` is false, with `completenessReason` set to that reason.
- A listing that leaves the book vanished. The API never says it sold.

## One item, every hotel

```php
$heads = $client->furni()->item('throne')->market()->get();
$heads->on(Hotel::COM);    // that hotel's head, or null when never priced there
$heads->head(Hotel::COM);  // the same; head() without a hotel throws on an every-hotel answer
$client->hotel(Hotel::NL)->furni()->item('throne')->market()->get()->head();   // NL's only
```

On a list page, attach each item's head on the context's hotel with `with(FurniData::Market)`:
one request per item, after the list, counted by the fan-out limit (guide 10).

```php
$hits = $client->hotel(Hotel::NL)->furni()->search('troon')->with(FurniData::Market)->allowPartial()->take(10)->list();
foreach ($hits as $hit) {
    $head = $hit->market->head();   // null: never priced on NL
}
```

The item book (`offers()`) and serials (`serials()`) are per hotel. From the client, without a
hotel, they throw `HotelContextRequiredException` before any request.

## Following price changes: `watch()`

Re-walking thirteen thousand heads to find what changed is wasteful. Poll the changes instead,
and keep the **watermark** the SDK hands back:

```php
$watch = $market->prices()->watch($stored === null ? null : Watermark::fromString($stored));
$delta = $watch->poll();                  // the first poll, without a watermark, walks everything
foreach ($delta as $row) {
    $table[$row->classname()] = $row->head;   // upsert: rows can repeat
}
$stored = $delta->watermark->toString();
```

- The watermark is the walk's oldest `meta.freshness.as_of` minus 60 s: the overlap that catches
  a row which became visible after its stamp. The SDK never uses your clock. Rows repeat from one
  poll to the next because of that overlap, so always upsert by classname.
- A row can appear because it was re-stamped, not only because its price moved.
- A page that only updates **the rows it rendered** can start from that page instead of a full
  walk: `Watermark::fromPage($page)` (its stamp minus the overlap). Rows on other pages were never
  seen, so a whole table always starts from `watch()->poll()`.
- **An expiry is silent to deltas**: it keeps the head's stamp. Walk the expired heads on your own
  schedule, or refresh in full now and then:

  ```php
  foreach ($watch->expired() as $row) { unset($table[$row->classname()]); }
  ```

- `watch()` keeps item filters (category, line, type, tradeable, ltd) and refuses filters a head
  can move across between polls (`state`, prices), since a delta would miss that.

## One watch per hotel

`watch()` polls per caller. If every visitor's page polls with its own watermark, the API sees one
delta walk per visitor, and none of them share a cache entry. A busy site keeps **one** price table
per hotel instead: a scheduled poller refreshes it, and pages only read it.

Executed in CI: `examples/guides/market-watch.php`.

```php
// The poller: cron every minute (or guide 11's scheduled job), never a page request.
$lock = fopen($lockPath, 'c');
if (! flock($lock, LOCK_EX | LOCK_NB)) {
    return;                                    // the previous run is still going: don't poll twice
}
$state = $store->get('furni.market.watch.nl') ?? ['watermark' => null, 'heads' => [], 'polls' => 0];
$prices = $client->hotel(Hotel::NL)->market()->prices();

$delta = $prices->watch($state['watermark'] === null ? null : Watermark::fromString($state['watermark']))->poll();
foreach ($delta as $row) {
    $state['heads'][$row->classname()] = $row->head;        // upsert
}
$state['watermark'] = $delta->watermark->toString();
if (++$state['polls'] % 10 === 0) {                          // expiries never appear in a delta
    foreach ($prices->watch($delta->watermark)->expired() as $row) {
        unset($state['heads'][$row->classname()]);
    }
}
$store->set('furni.market.watch.nl', $state);
flock($lock, LOCK_UN);

// A page request: read the table; no request to Furni.info at all.
$heads = $store->get('furni.market.watch.nl')['heads'] ?? [];
```

- `$store` is your application's PSR-16 cache. Results are plain, serializable data, so heads
  store as they are.
- **The lock** keeps a slow run from overlapping the next one. PSR-16 has no atomic "add", so the
  recipe locks a file, which is atomic on one host. With several hosts, use your store's own lock
  (Laravel's `Cache::lock()`, `symfony/lock`) or a scheduler that runs one instance
  (`withoutOverlapping()`, guide 11).
- **The first run is a full walk**, about 14 pages for a hotel's thirteen thousand heads. Later
  runs are one or two pages of changes.
- **Expired heads** leave the table on the expired walk's schedule. Walk more often if your page
  must never show a head past its bound. A periodic full refresh (reset the watermark to null) is
  the simplest way to rebuild the table from scratch.
- How fresh a reader's table is: `$state['watermark']` plus the 60 s overlap is how far back the
  last poll looked. Pages that need to say "as of" show the newest head's `freshness->asOf`, never
  the time the poller ran.

Not an SDK class on purpose: storage, locking and refresh policy are your application's choices.

## A consistent book: `snapshot()`

A cursor is a position, not a snapshot. A walk that spans a sweep can see an entry twice or not
at all. When you need one sweep's set, ask for it:

```php
$book = $market->offers()->filter(ltd: true)->snapshot();   // every page from one sweep
$book->asOf; $book->restarts; $book->complete;
```

When the sweep moves mid-walk, the SDK starts again from the first page, at most `maxRestarts`
times (default 2). It then throws `SnapshotUnstableException` rather than return a partial set.
Each restart costs a full walk. Prices have no `snapshot()`: their stamps move about every minute,
so use `watch()` instead.

## Serials and the LTD registry

```php
$lines = $market->ltd()->filter(openOnly: true)->sortBy(LtdSort::CheapestOpen)->page(limit: 50);
$history = $client->hotel(Hotel::NL)->furni()->item('wf_ltdproto_act_toggle_state')->market()->serials()->filter(serial: 12)->get();
```

Only serials seen listed while a sweep ran are known, so the counts are lower bounds and
`firstSeenAt` is never a release date. A serial listed twice is two sightings. An item that
carries no serials answers `known_empty` with `NotLimitedEdition`. An item whose classname begins `nft_` is not
traded on Habbo's Marketplace: its price is `known_empty` with `NotMarketplaceTraded` on every hotel (**Since
1.0.0-beta.3**; add the case to any `match` over `AvailabilityReason` without a default arm).

## The market log: what changed, and when

`$market->events()` is the hotel's log, newest first, as one event stream, with
the grammar of guide 15: `types()`, `between()`, `since()`, `page()`, `stream()`, `watch()`.
`filter(classname:)` narrows it to one item, as does `->furni()->item($cn)->market()->events()`
on a hotel context.

```php
$log = $nl->market()->events()->types(MarketEventType::PriceDropped, MarketEventType::OfferListed)->since($from)->page();
foreach ($log as $event) {
    $when = $event->timing->earliest === null ? 'by '.$event->timing->latest->format('H:i')
        : 'between '.$event->timing->earliest->format('H:i').' and '.$event->timing->latest->format('H:i');
    echo match ($event->type) {
        MarketEventType::PriceDropped => "{$event->subject->name} fell to {$event->after?->currentPrice}c {$when}",
        MarketEventType::OfferListed => "{$event->subject->name} listed at {$event->listing?->price}c {$when}",
        MarketEventType::OfferVanished => "An offer for {$event->subject->name} went {$when}",   // never "sold"
        default => "{$event->subject->name}: {$event->type->value} {$when}",
    }, "\n";
}
```

- **Two kinds, two precisions.** Item-level events (`Listed`, `Delisted`, `PriceDropped`,
  `PriceRose`, `Appeared`, `Disappeared`; `timing->basis` `scrape_diff`) compare an item's price-head
  observations, so they are bounded by that item's cadence: a quiet item's change can surface up to
  six hours late. Listing events (`OfferListed`, `OfferVanished`; `sweep_diff`) come from
  consecutive sweeps: one sweep (about seven minutes) for a listing, two for a vanished one. Always
  word the window from `timing->earliest` and `latest`.
- **A side is a state or a listing.** `before`/`after` are `MarketState` (`openOffers`,
  `currentPrice`) for item-level events; a listing event's listing is `$event->listing` (the market's
  `ListingEntry`), and its other side is null.
- **Say "seen by", not "at", for a wide window.** A quiet item's change can have happened any time in the hours
  before it surfaced, so `timing->earliest` to `timing->latest` may span half a day. On a long window show
  the day it was seen by (“seen by 2 Jul”, from `latest`), and keep the exact time for events whose window is
  minutes wide.
- **Vanished is not sold.** An offer that vanished was sold, expired or withdrawn; `isRemoval()`
  marks the two types that never assert a cause.
- **The log settles and is corrected.** Rows younger than two minutes are held back, and the item
  half is reconciled daily, so pages younger than three days may still change (the server caches
  them as such); older pages are stable.
- **Halves and gaps are data.** The listing half begins 2026-09-15 on every hotel
  (`meta()->coverage`); `event-feed-not-collected` (`not_collected`, or `complete: false` when only one
  half is held), `unresolved-listings-omitted` (`complete: false`: a listing whose item cannot be
  identified emits no event) and `event-feed-lagging` (`stale`) come back as data, as everywhere.

`watch()` catches up from a stored watermark exactly as in guide 15 (the newest
`detected_at` served minus 120 s, so the overlap repeats events: key them on `id`).

## Movers

```php
$up = $nl->market()->movers()->filter(window: MoverWindow::Days7, direction: MoveDirection::Up, minSold: 3)->page();
foreach ($up as $m) {
    echo "{$m->furni->name}: {$m->priceFrom}c → {$m->priceTo}c (".round($m->change * 100).'%)', $m->soldCountWindow === null ? '' : ", {$m->soldCountWindow} sold", "\n";
}
```

The board is ordered by the size of the move. For `MoverWindow::Hours24` there is no sales
figure (Habbo publishes sales per closed day): `soldCountWindow` is null and `minSold` is not
applied, so a thinly traded item can top the board; say so on the page. For the 7-day and 30-day
windows `priceFrom` and `priceTo` are daily averages of closed days, not current prices: `fromDay`
and `toDay` (since 1.0.0-beta.2) are the days they average (both null for 24h, where `priceTo` is the current price). A window whose inputs are
not collected yet throws `DataUnavailableException` (`window-not-collected`), never a 400.

## Stats, deals, trending and volume

```php
$market = $client->hotel(Hotel::NL)->market();
$stats = $market->stats()->get();             // MarketStats; cost 1
$deals = $market->deals()->filter(minDiscount: 0.25, minConfidence: DealConfidence::High)->sortBy(DealSort::CurrentPrice)->page();
$hot   = $market->trending()->filter(minVelocity: 2)->page();
$top   = $market->volume()->filter(window: MoverWindow::Days30, by: VolumeBy::Sales)->page();
```

All four are computed from Habbo's published daily sales, so read what the answer says about its inputs:

- `meta()->availability->complete` is false (`history-acquisition-unverified`) when a closed day in the window lacks a verified
  acquisition record: the sums are lower bounds, never "zero sales" for an unobserved item. Say so on the page.
- `meta()->population` is the set the figures cover: scope `acquired_items` (an open string: show it as the server states it),
  `size`, and `of`/`share` only when stated (they may be null), with a `note`.
- `meta()->credits` (stats) lists the credit texts of archived days the sums read, available to show with the figures
  (not required). The daily history points carry their own `source` and `credit`, likewise available to show.
- `MarketStats::$openOffers` is null until every group's count was observed at the latest sweep.
- The four sums (`trades24h`, `trades7d`, `creditVolume24h`, `creditVolume7d`) are null when there is no data for
  their day: the boundary day (24h), or every one of the seven days (7d), has no row for the hotel in Furni.info's data (a
  day Habbo published nothing, or a gap in Furni.info's own archive). Null is "no data for that day", never zero and
  never "no trades": say "not known", not 0. The answer is then also incomplete (`history-acquisition-unverified`).
- A `Deal` is a computation, not advice: `discount` is `1 − currentPrice / referencePrice`, reproducible from the row; its
  `confidence` (`DealConfidence`) says how much data stood behind the reference price. A deal can be gone before the next refresh.
- Empty is data: `no-deals-match`, `no-trending-items` and `no-volume-in-window` are `known_empty`; `insight-not-refreshed`
  and `stats-not-refreshed` are `stale` with rows still served.

`Furni\Testing\InsightFixtures::answer(...)` serves every one of these cases to a `MockTransport` (the class doc maps a hotel to a case).

## Testing a market page

`Furni\Testing\MarketFixtures` serves contract-valid market answers to `MockTransport` (guide 8):
every state, every availability, both kinds, and a delta sequence.

```php
$client = Furni::client('test-key', transport: MarketFixtures::transport());
$client = Furni::client('test-key', transport: (new MockTransport())->push(MarketFixtures::bookStaleIncomplete()));
$client = Furni::client('test-key', transport: MarketFixtures::deltaTransport());   // DELTA_W0, DELTA_W1
```

The same transport answers the market log on every hotel: every event type, wide and narrow
windows, two LTD listings, the filters and a second page, a catch-up from `MarketFixtures::LOG_W0`
that repeats the head's newest event and adds one, `event-feed-lagging` (FR),
`unresolved-listings-omitted` (DE), the listing half missing (ES), no log at all (FI), and one
item's log (throne, an LTD, `MarketFixtures::QUIET` with none, an unknown item's 404).
`Furni\Testing\StatsFixtures` answers the movers: three windows (24h without a sales figure), both
directions, the server's default filters, `no-movers-match`, and FI's 30-day window not collected.

Back to the [guide index](README.md).
