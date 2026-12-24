# Changelog

## Unreleased

## 1.0.0-beta.6 — 2026-12-24

The same code as 1.0.0-beta.5, with the right version string (see below). The guides and the method reference mark each feature added since 1.0.0-beta.4 **Since 1.0.0-beta.5**, because that is the release whose code first had it. The contract is pinned to the live release.

- Added `RoomSpec::withStack(RoomStack ...)`, `RoomStack::at($x, $y, $dir)->with('classname', new StackItem(...))` and `StackItem` (`classname`, `state`, `dir`, `ghost`, `hidden`, `animate`): the RoomSpec `stacks[]` the server places, each furni resting on the highest point under its footprint. The SDK does no height maths; heights are worked out by the server and, for a composed room, frozen when it is created.
- Added `FloorItem::AUTO` for `"z": "auto"`: `FloorItem::$z` accepts it, `null` is still omitted (the server reads it as 0), and any other string throws `InvalidArgumentException`. Before, `RoomSpec::fromArray()` dropped a `"z": "auto"` to `null` without a word.
- Changed `RoomSpec::fromArray()` and `toArray()` to round-trip `stacks` and `z: "auto"`. The items of a stack count toward the 2,000-item limit that `composedRooms()->create()` checks before it sends.
- Changed what a hand-item id means, following the API: the `id` of `$client->handItems()` rows, the id of `$client->render()->handItem($id)` and the N of `Action::carry(N)` / `Action::drink(N)` (and of `crr=N` / `drk=N` on every avatar render) are the game's own hand-item ids, 0–9999. Until 2026-12-17 the API keyed the list and the hand-item render by the number of the art's sprite, so a stored id can now name a different item, and rows that existed only as sprite numbers are gone. Re-read ids from `handItems()`. Carry and drink resolve separately, so a row can have drink art without carry art. The avatar render draws the game's default art for an id the table does not list; `render()->handItem()` still answers `404 no-such-hand-item` for one that is not in the list, and `400 invalid-hand-item-id` for ten digits or more. No type or call changes; `RenderFixtures` answers the 400 for ten digits or more.

## 1.0.0-beta.5 — 2026-12-24

Contains the changes listed under 1.0.0-beta.6, but its `Version::SDK`, and so its `User-Agent`, still reads `1.0.0-beta.4`. Use 1.0.0-beta.6.

## 1.0.0-beta.4 — 2026-12-17

The guides and the method reference mark each feature added since 1.0.0-beta.3 **Since 1.0.0-beta.4**. The contract is pinned to the live release.

- Added `$client->render()->handItem($id)` (`HandItemRender`): `GET /v1/render/hand-item/{id}[@Nx].{png|webp}`, one hand item's own art without an avatar. `mode(HandMode)`, `direction(0–7)` (exact, never snapped), `scale()`, `format()` (`webp` or `png`; `apng` and `gif` throw before any request) and `cacheBuster()`, keyless and browser-safe. `fetch()` exposes `RenderImage::mode()`, `availableDirections()` and `availableModes()`, and `fetchPath()` accepts the route.
- Added `NoSuchHandItemException` (`no-such-hand-item`) and `NoHandItemArtException` (`no-hand-item-art`, with `availableDirections()` and `availableModes()` read from the problem body or from the `X-Available-*` headers of an error pixel). Both extend `NotFoundException`, which is no longer `final`. `invalid-hand-item-id` and `unsupported-format` are `BadRequestException`s with those slugs.
- Added `FurniSort::FirstSeen` and `FirstSeenDesc` for the catalogue list. Each row of `/furni` has `FurniEntry::$observations` (`FurniListObservations`: `firstSeenAt`, `earliestKnownAt` and `earliestKnownPrecision`, all null together when neither is held), and `FurniSummary::$observations` is null on every other list. An item's detail `FurniObservations` gains `earliestKnownAt` and `earliestKnownPrecision` (`EarliestKnownPrecision`: `Observed`, `ArchiveCapture`). `earliestKnownAt` says the item existed by then; it is not a release date.
- Added `RenderImage::canvasOrigin()`: `X-Render-Canvas-Origin` on furni renders of 64-px art, `[x, y]` in output pixels (either may be negative; null for other sizes and for a `304`).
- Hourly history with `period=all` needs no change: `HistoryPeriod::All` already exists.
- Added the RoomSpec limits to ad-hoc room renders (`room()`, `postedRoom()`): `422 too-many-items` (`TooManyItemsException`, over 2,000 floor items) and `422 too-many-wall-items` (`TooManyWallItemsException`, over 500), and a plan of more than 72 rows or a row of more than 72 tiles is `422 invalid-spec` (`InvalidSpecException`) on both. `composedRooms()->create()` checks the plan before it sends, as it does the item counts.
- Added the room-render turn: only one room render that is not already cached runs at a time per address, so a second room miss is `429 rate-limit-exceeded` (`RateLimitExceededException`, `layer()` `ip`, `retryAfter()` 5 s). Cached renders and 304s never take that turn.
- Added `FurniFacts::$behaviours->declared` (`DeclaredBehaviours`, null only against a server older than 2026-12-17: `sit`, `lay`, `stand`, `stack`): whether the item's furnidata declares each behaviour. An undeclared behaviour is still served `false` until 2027-01-17, which means not declared, not that the item cannot do it; from that date it is `null`, so `Behaviours::$sit`, `$lay`, `$stand` and `$stack` are `?bool` already and read as `=== true`.
- Documented hourly market history's freshness: `nextExpectedAt` is when the hourly feed's next closed hour should land (an estimate for the dataset, not the item), and `asOf` is the end of the item's newest hour in the window.
- Changed the test fixtures: `/furni` and furni detail fixtures carry the observation fields, and `RenderFixtures` serves hand items (`1` has carry and drink art, `76` carry only, anything else is unknown) and a canvas origin on furni renders.
- Added optional cookie-free Umami analytics to the reference fansite, off unless a website id is set.

## 1.0.0-beta.3 — 2026-12-16

The guides and the method reference mark each feature added since 1.0.0-beta.2 **Since 1.0.0-beta.3**. The contract is pinned to the live release.

- Changed `MarketFixtures::history()` to serve thirty closed days of daily points for any item on any hotel but TR, as the live API does. TR is the one hotel that answers `not_collected` `daily-not-collected` ("No daily point is served for this hotel yet."); `historyDailyNotCollected()` is now TR daily. The captured example moved to `furni.throne.market.history@hotel=tr&resolution=daily.json`.
- Corrected the history docs: daily history is served, so asking for `resolution(HistoryResolution::Daily)` no longer throws except for a hotel with no daily point yet. The credit texts on relayed daily rows (`credit`, `meta()->credits`) are available to show with the figure, not required. The search guide explains home-hotel-first ranking and `matchedHotel`. Guide 18 and `RoomSpec::withDecor()` explain landscape ids (`{sky}.{scene}`, shown only through wall windows, `unknown-landscape` on a miss).
- Added `matchedHotel` (`Hotel|null`) to furni search matches: the hotel whose name text matched, null when the classname matched. With `hotel`, a furni search lists that hotel's matches first, so `score` is no longer monotonic down the list.
- Added `Ref::$image` (`BadgeImage|null`): a badge reference says whether its art exists and in which format. Null on every other kind of reference.
- Added `OutfitValuation::$totalReason` (`OutfitTotalReason|null`: `NoTradeableParts`, `NoCurrentPrices`): why `total` is null.
- Added `AvailabilityReason::NotMarketplaceTraded`: an item whose classname begins `nft_` is not traded on Habbo's Marketplace, so its price is `known_empty` with this reason on every hotel. If you `match` over `AvailabilityReason` without a default arm, add this case.
- Documented that `release_year` is the estimated year of the item's current art, not its launch year (`null`: older than 2014 or unknown), and that `sort=release` and `same_release` work on that estimate; `capabilities.nft` does not say an item is traded.
- Added `known()` to every response-side enum (`Hotel::known()` already existed): the real cases without `Unrecognized`, for pickers and tables. The method reference's enum list leaves `Unrecognized` out and says so.
- Added `ResultList::last()` beside `first()`.
- `furni()->item($cn)->market()->history()` asks for `resolution=hourly` unless you call `resolution()`: the server's own default is daily, which is served now (closed days, from the hotel's first served day; `DailyNotCollected` only while a hotel has none yet), but the SDK keeps hourly as its default.
- A render fetch that fails with `X-Error: not-found` on a badge says "Badge X2603 has no published art"; every other image-route error names the status and `X-Error` instead of "without a problem document" (image routes answer errors as a pixel by design).
- Guides: guide 1 shows `cache:` from the first example and warns once about `use Furni\Furni;` against the root namespace; guide 2 documents `known()`, `last()` and readonly list properties; guide 9 explains `raw()`; guide 12 on wording a wide event window ("seen by"); guide 17 no longer says sorts ascend everywhere.
- Added every public enum, with its cases and backing values, to `docs/reference/METHODS.md` (generated, with a staleness test).
- Added guide 19, "Setting up a fansite": a persistent cache, what the burst and daily limits mean for a page that makes N calls, and a clean "busy" page. Guide 18 says what keyless means (cost 0, but the burst and per-address limits still apply).
- Guide 2 says a result list is not an array. Reading, writing or unsetting an offset (`$list[0]`) now throws a `LogicException` that points at `first()`, iteration and `toArray()`; `isset($list[0])` is simply false, so template engines such as Twig keep working.

## 1.0.0-beta.2 — 2026-12-15

The guides and the method reference mark each feature added since 1.0.0-beta.1 **Since 1.0.0-beta.2**.
The Composer package now includes `docs/`. `Furni\Version::SDK` now reports the release (beta.1 sent `furni-php/0.1.0-dev` in its User-Agent).

- Added `docs/llms.txt` (an index in the llmstxt.org format: what the SDK is, the install line, the guides in reading order, the references) and `docs/llms-sdk.txt` (that index, every guide and the method reference in one file). Both are generated, and a test fails when they are stale.
- Added `docs/reference/METHODS.md`: every public method of every resource family with its parameters, return type and declared exceptions, the map from API error slugs to exception classes, and the namespace of every public class. Generated, with a staleness test.
- The Composer package now ships `docs/`, so an agent or a person reads documentation that matches the installed version. This takes effect with the next tagged release. The README points at `vendor/furni/furni-php/docs/llms.txt`.
- The install line is `composer require furni/furni-php:^1.0@beta` (README, guides 1 and 11): while only beta releases of 1.0 exist, the plain command fails.
- Guide 5's exception table is generated from the code, and now lists every exception (`PrivateProfileException` was missing).
- Fixed an unfinished sentence in guide 2 about `upcoming()` and `line()`.
- `MarketFixtures` answers the market log (`/market/events`, `/furni/{cn}/market/events`) with cadence class `warm`, as the contract says; they said `near_realtime`.
- Added `$client->hotel(Hotel::NL)->search($q)`: the best few users, groups, rooms, furni and badges for one hotel in one request, grouped by kind. `types(SearchKind ...)` narrows the kinds, `take(1..10)` sets the hits per kind and `get()` returns a `HotelSearch` with five nullable `SearchSection`s. A section is null when the kind was not requested or could not be served; `unavailable()` names the kinds that failed, and the call still succeeds.
- Added `$client->badges()->search($q)` (and `$client->hotel(...)->badges()->search($q)`): fuzzy, ranked badge discovery by any hotel's name or by code, 1 to 25 hits (`take()`, `list()`, `first()`).
- Added `->furni()->item($cn)->similar()`: items that resemble one by line, category, price band and co-listing, each with its `reasons` and, on a hotel context, its `price`. `take(1..25)`, `list()`, `first()`.
- Added `Furni\Testing\SearchFixtures`, contract-valid answers and a transport for the three, so a search box or a finder can be tested without the network.
- `Mover` has `fromDay` and `toDay`: for the 7-day and 30-day windows the two prices are daily averages of closed days, and these are the days. Both are null for 24h.
- `Quota` has `daily` (the account pool, the app cap and the publishable scope, each with `used` and `remaining`, and the `binding` layer), and `QuotaLimits` has `accountDailyRequests`, `appDailyCap` and `publishableDailyRequests`. All are null from a server that does not state them. `RateLimitExceededException::layer()` may also return `app_daily` and `publishable_daily`.
- New availability reasons: `section-unavailable`, `section-timeout`, `section-failed`, `no-similar-items`.
- The erasures request is labelled `erasures.list`, as the API names it, in diagnostics and logs.
- The V2 example's scrape guard answers a cached live-update or suggest response with its own JSON headers, and SCRAPE-GUARD.md lists the guard's known limits.
- The V2 example has a scrape guard, so a demo's server-side key can't be used to read Furni.info in bulk: per-visitor request, API-call, paging and write limits (429 with `Retry-After`), a per-request cap on API calls, a daily budget (503 when spent), a short answer cache for the live-update and suggest routes, a render-option filter on the image proxy, and `robots.txt`. On in live mode; see `examples/reference-fansite-v2/docs/SCRAPE-GUARD.md`.
- `MarketStats::$trades24h`, `$trades7d`, `$creditVolume24h` and `$creditVolume7d` are now `?int`. Null means there is no data for that day (the boundary day, or every one of the seven), never zero; the answer is then also incomplete (`history-acquisition-unverified`). Code that treated them as `int` must handle null. `InsightFixtures` gains an `it` case with the four sums null. The V2 example's market-stats page says "not known" for a null sum.
- The V2 example's hotel page names every collection lane in words, including Deals, Trending, Trading volume and Price movers, instead of showing the raw dataset key.
- The example fansites build their picture URLs with `render()` on `/v1` and no longer use the retired `/v0` renderer. Their `images` setting defaults to `render`; the old value `furni-v0` now means `render`.

## 1.0.0-beta.1

First public release.

- Deprecation notices: read `deprecation()` on a result or response.
- Exceptions and their dumps no longer carry credentials: a server that repeats the key it was sent in an error text does not put it in the message, the problem or `print_r()`. `response()` keeps exactly what was received.
