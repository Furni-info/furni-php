# Method reference

Generated from the SDK's classes by `tools/generate-model-reference.php`; do not edit by hand.
Each family lists the public methods of its classes: parameters, return type, and the
exceptions the method's docblock declares. A method with no `Throws` line can still raise the
errors under "Errors" below, because any request can fail. Start from `Client` (`$client->...`)
and follow the return types; the fields of the results are in [MODELS.md](MODELS.md).

## Client

### Client

A Furni.info client, and the **canonical context**: no hotel, the API's canonical semantics. `$client->furni()` means "no hotel parameter", never "all hotels".

- `badges(): BadgesQuery` — Every badge code with its art and hotels. Counts, rarity and owners are on `$client->hotel(…)->badges()`. Getting it makes no request.
- `bundles(): BundlesQuery` — The room bundles: `page()`, `stream()`, `get()`… Getting it makes no request.
- `clothing(): ClothingQuery`
- `composedRooms(): ComposedRooms` — Composed rooms: RoomSpecs your app stores once and renders by a stable id (`/v1/rooms/composed`; create and delete need a secret key). See `ComposedRooms`.
- `concurrently(\Closure(): T ... $tasks): ConcurrentResults<T>` — Runs independent tasks concurrently and returns their results in the order given. Write each task as ordinary code; requests from all tasks go out together over one connection pool (bounded by the profile's `maxInFlight`), waits never block other tasks, and identical in-flight requests are shared (coalesced).
- `concurrentlySettled(\Closure(): T ... $tasks): ConcurrentResults<T|FurniException>` — Like `concurrently()`, but a task that fails with a Furni.info error does not stop the batch: that task's result **is** its exception, and every other task runs to completion. For pages that isolate sections, without a try/catch per task:
- `config(): Config`
- `coverage(): CoverageQuery` — The coverage ledger: which datasets are collected on which hotels, since when, how live.
- `crackables(): CrackablesQuery` — The crackable containers and their loot: `page()`, `get()`… Getting it makes no request.
- `effects(): EffectsQuery` — The effect and dance catalogue: `filter()`, `list()`. Getting it makes no request.
- `erasures(): ErasuresQuery` — Erasure notices (`GET /v1/erasures`): Habbos whose stored data your app must delete. Opt-in: read them with `page()`/`stream()`, or run `sync()` on a schedule. See `ErasuresQuery`.
- `events(): Events` — The client's diagnostic events: what each request did (served from the cache, sent, retried, failed). Shared by every context derived from this client. Listening is optional and changes nothing the SDK does; see `Events`.
- `figures(): FiguresResource` — The figure utilities: `decode($figure)` and `encode($items)` need no API key; `sets()` and `palettes()` (the figure data) do. No request until a terminal is called.
- `furni(): FurniQuery` — The furni catalogue: `page()`, `stream()`, `search()`, `get()`, `find()`, `item()`… Getting it makes no request.
- `handItems(): HandItemsQuery` — The hand-item reference: `filter()`, `list()`. Getting it makes no request.
- `hotel(Hotel|string $hotel): HotelContext` — A hotel context. Every query built from it sends this hotel wherever the operation's contract declares a hotel parameter, with exactly that parameter's meaning, and ignores it for hotel-independent operations. `'all'` is not a hotel.
- `hotels(): HotelsQuery` — The nine hotels and which datasets are collected on each.
- `meta(): MetaResource` — Platform status: `health()`, `quota()`.
- `raw(): RawClient` — Call any path directly through the SDK's pipeline.
- `recipes(): RecipesQuery` — The crafting graph: `page()`, `get($output)`, `tables()`, `table($cn)`… Getting it makes no request.
- `render(): Render` — Render URLs (`/v1/render/*`): furni, showcase, avatar, user, clothing, outfit, part and room images as canonical URLs. No request, no key: see `Render`.
- `roomDecor(): RoomDecorQuery` — The room decor catalogue: `get()`. Keyless and global; getting it makes no request.
- `withCache(CacheMode $mode): Client` — A context that uses the cache differently: `Cache::revalidate()` always asks the server (the stored ETag is still sent, so an unchanged representation costs a 304, not a new body); `Cache::bypass()` neither reads nor writes it. Inherited by hotel contexts and `raw()`.
- `withProfile(Profile $profile): Client` — A context that waits according to another profile, e.g. `Profile::background()` in a worker.

### Furni

The front door.

- `static client(string|null $apiKey = null, string $baseUrl = Config::DEFAULT_BASE_URL, string|null $appName = null, array<string, string> $headers = [], Transport|null $transport = null, Profile|null $profile = null, float|null $connectTimeout = null, float|null $timeout = null, Clock|null $clock = null, Sleeper|null $sleeper = null, CacheStore|CacheInterface|null $cache = null, bool $partitionCacheByKey = false, int $cacheRetention = CachePolicy::DEFAULT_RETENTION, int|null $fanOutLimit = Config::DEFAULT_FAN_OUT_LIMIT, LoggerInterface|null $logger = null, RepeatedRequests|null $repeatedRequests = null, string|null $feedToken = null, ErasedSubjects|null $erasedSubjects = null): Client`

### HotelContext

A hotel context: `$client->hotel(Hotel::NL)`.

- `achievements(): AchievementsQuery` — This hotel's achievement catalogue: `page()`, `stream()`, `get($achievementId)`.
- `activity(): ActivityQuery` — This hotel's activity ticker over public profiles: `types()`, `between()`, `page()`. No `watch()`: it is a filtered view.
- `badges(): HotelBadgesQuery` — The hotel's badges with their counts and rarity there, `get($code)`, and `item($code)->owners()`. Getting it makes no request.
- `bundles(): BundlesQuery` — The room bundles with names localized to this hotel and valuations on it (observations stay NL's): `page()`, `stream()`, `get()`… Getting it makes no request.
- `clothing(): HotelClothingQuery`
- `coverage(): CoverageQuery` — This hotel's rows of the coverage ledger.
- `crackables(): CrackablesQuery` — The crackable containers with names localized to this hotel and valuations on it: `page()`, `get()`… Getting it makes no request.
- `effects(): EffectsQuery` — The effect and dance catalogue with names localized to this hotel: `filter()`, `list()`. Getting it makes no request.
- `figures(): FiguresResource` — The figure utilities, with item names localized to this hotel: `decode($figure)` and `encode($items)` need no API key; `sets()` and `palettes()` (hotel-independent) do. No request until a terminal is called.
- `furni(): FurniQuery` — The furni catalogue as this hotel serves it: localized names; lists are limited to the items this hotel carries, exact lookups are not: `page()`, `stream()`, `search()`, `get()`, `find()`, `item()`… Getting it makes no request.
- `groups(): GroupsResource` — This hotel's known groups: `resolve($badge)`, `get($groupId)`, `item($groupId)->members()`.
- `handItems(): HandItemsQuery` — The hand-item reference, names localized to this hotel: `filter()`, `list()`. Getting it makes no request.
- `leaderboards(): LeaderboardsResource` — The hotel's leaderboards: `get(Board::…)`, `mostWornClothing(part:)`. Getting it makes no request.
- `market(): MarketResource` — This hotel's marketplace: price heads, the open offer book and the LTD registry (`prices()`, `offers()`, `ltd()`). Getting it makes no request.
- `presence(): PresenceScope` — This hotel's online count: `get()` now, `history()` over time. Getting it makes no request.
- `recipes(): RecipesQuery` — The crafting graph with names localized to this hotel and valuations on it: `page()`, `get($output)`, `tables()`, `table($cn)`… Getting it makes no request.
- `rooms(): RoomsResource` — This hotel's rooms: `resolve(numericId: …)`, `get($roomId)`, `item($roomId)->ratings()`.
- `search(string $q): HotelSearchQuery` — One call for a search box: the best few users, groups, rooms, furni and badges matching `$q` on this hotel, grouped by kind (`types()`, `take()`, `get()`). 2–80 characters. Getting it makes no request until `get()`. **Since 1.0.0-beta.2.**
- `shop(): ShopResource`
- `users(): UsersResource` — This hotel's users: `resolve($name)`, `item($habboId)` for the profile and its subresources. Getting it makes no request.
- `withCache(CacheMode $mode): HotelContext` — The same hotel, using the cache differently (see `Client::withCache()`).
- `withProfile(Profile $profile): HotelContext` — The same hotel, waiting according to another profile.

## Achievements

### AchievementsQuery

`->achievements()`: the hotel's achievement catalogue with level ladders. Ids are hotel-scoped.

Also has the methods of `PaginatedQuery`.

- `filter(string|null $category = null, string|null $state = null): AchievementsQuery` — Narrows the list; calls merge, null means "not set".
- `find(int $achievementId): ?AchievementDetail` — Like `get()`, but null when the hotel has no achievement with that id (404).
- `first(): ?AchievementSummary` — The first row, or null: exactly one request with `limit=1`.
- `get(int $achievementId): AchievementDetail` — One achievement: its ladder, level badges and completion over the collected users. The catalogue's filters and sort do not apply. Throws: `NotFoundException`.
- `page(int|null $limit = null, string|null $cursor = null): Page<AchievementSummary>` — Exactly one page (one request).
- `sortBy(AchievementSort|string $sort): AchievementsQuery` — Orders the list: `AchievementSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<AchievementSummary>` — Every row, lazily, 500 per request as you iterate.
- `take(int $n): BoundedAchievementsQuery` — At most `n` rows: offers `list()`.

### BoundedAchievementsQuery

AchievementsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?AchievementSummary`
- `list(): ResultList<AchievementSummary>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedAchievementsQuery` — Another bound (replaces this one).

## Badges

### BadgeOwnersQuery

A badge's owner sample on one hotel: public profiles whose badge sets Furni.info collected, a sample of a sample (`meta()->population`: `sampled`, `size` returned, `of` all public observed owners). One bounded request, cost 1. Nobody observed is `KnownEmpty` (`no-observed-owners`); a badge the hotel lacks serves no sample at all (`not_covered`, `badge-not-on-hotel`), which `list()` throws as `DataUnavailableException`: never "nobody has it".

Also has the methods of `Query`.

- `first(): ?BadgeOwner` — The first owner, or null: one request with `limit=1`.
- `list(): ResultList<BadgeOwner>` — The sample, in the requested order (one request). Throws: `DataUnavailableException`.
- `sortBy(BadgeOwnerSort|string $sort): BadgeOwnersQuery` — Orders the sample: `BadgeOwnerSort::…`, or the wire form. `Random` repeats until the freshness window moves.
- `take(int $n): BadgeOwnersQuery` — At most `n` owners (1–50; sent as `limit`). Without it the server's default (20) applies.

### BadgeScope

`$client->hotel(…)->badges()->item($code)`: one badge on one hotel. Getting it makes no request.

- `owners(): BadgeOwnersQuery` — A bounded sample of the public players we've seen holding it (at most 50; cost 1).

### BadgesQuery

`$client->badges()`: every badge code with its art and the hotels it exists on (no counts). Counts, rarity and the count sorts need a hotel: `$client->hotel(…)->badges()`, which has them.

Also has the methods of `PaginatedQuery`.

- `changedSince(DateTimeInterface|string $since): BadgesQuery` — Only badges changed at or after this moment (each row's own change stamp); a watermark for incremental sync.
- `filter(string|null $q = null, bool|null $achievement = null): BadgesQuery` — Narrows the list; calls merge, null means "not set".
- `find(string $code): ?BadgeDetail` — Like `get()`, but null when the code is unknown (404).
- `first(): ?BadgeSummary` — The first row, or null: exactly one request with `limit=1`.
- `get(string $code): BadgeDetail` — One badge by code (cost 1). Throws: `NotFoundException`.
- `page(int|null $limit = null, string|null $cursor = null): Page<BadgeSummary>` — Exactly one page (one request; cost 2), with `total`.
- `search(string $text): BadgeSearchQuery` — Fuzzy, ranked discovery of badges by any hotel's name or by code (1–25 hits, cost 1): a ranked sample with `list()`, `first()` and `take()`, not a page. On a hotel context names are that hotel's. **Since 1.0.0-beta.2.**
- `sortBy(BadgeSort $sort): BadgesQuery` — Orders the list; the count sorts are on `$client->hotel(…)->badges()`.
- `stream(): Stream<BadgeSummary>` — Every badge, lazily, 500 per request as you iterate.
- `take(int $n): BoundedBadgesQuery` — At most `n` rows: offers `list()`.

### BoundedBadgesQuery

A badge list bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?BadgeSummary`
- `list(): ResultList<BadgeSummary>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedBadgesQuery` — Another bound (replaces this one).

### HotelBadgesQuery

`$client->hotel(…)->badges()`: the hotel's badges, each with its `facet` there (Habbo's owner count and rarity, and what Furni.info observed of fully collected players), so the count filters and sorts exist here only.

Also has the methods of `PaginatedQuery`.

- `changedSince(DateTimeInterface|string $since): HotelBadgesQuery` — Only badges changed at or after this moment (each row's own change stamp); a watermark for incremental sync.
- `filter(string|null $q = null, bool|null $achievement = null, RarityTier|string|null $rarity = null): HotelBadgesQuery` — Narrows the list; calls merge, null means "not set".
- `find(string $code): ?BadgeDetail` — Like `get()`, but null when the code is unknown (404).
- `first(): ?BadgeSummary` — The first row, or null: exactly one request with `limit=1`.
- `get(string $code): BadgeDetail` — One badge by code (cost 1). Throws: `NotFoundException`.
- `item(string $code): BadgeScope` — One badge on this hotel: its owner sample (no request until a terminal).
- `page(int|null $limit = null, string|null $cursor = null): Page<BadgeSummary>` — Exactly one page (one request; cost 2), with `total`.
- `search(string $text): BadgeSearchQuery` — Fuzzy, ranked discovery of badges by any hotel's name or by code (1–25 hits, cost 1): a ranked sample with `list()`, `first()` and `take()`, not a page. On a hotel context names are that hotel's. **Since 1.0.0-beta.2.**
- `sortBy(HotelBadgeSort|BadgeSort|string $sort): HotelBadgesQuery` — Orders the list: `HotelBadgeSort::…` (or a `BadgeSort`), or the wire form; undocumented sorts fail here.
- `stream(): Stream<BadgeSummary>` — Every badge, lazily, 500 per request as you iterate.
- `take(int $n): BoundedBadgesQuery` — At most `n` rows: offers `list()`.

## Bundles

### BoundedBundlesQuery

The bundles.index list bounded by `take(n)`: at most `n` entries, so `list()` is offered. Each request asks for `min(remaining, 200)`; it stops as soon as it has `n` or there is no next page.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): BoundedBundlesQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): BoundedBundlesQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(string|Ref|FurniResult|null $contains = null, bool|null $exclusive = null, bool|null $inShop = null, DateTimeInterface|string|null $changedSince = null): BoundedBundlesQuery` — Narrows the bundle list (`/bundles` filters); calls merge, null means "not set".
- `first(): ?BundleEntry`
- `list(): ResultList<BundleEntry>` — Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
- `sortBy(BundleSort|string $sort): BoundedBundlesQuery` — Orders the list: `BundleSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream`
- `take(int $n): BoundedBundlesQuery` — Another bound (replaces this one).
- `with(BundleData ... $data): BoundedBundlesQuery` — Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated.
- `withoutFanOutLimit(): BoundedBundlesQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### BundlesQuery

`$client->bundles()` / `$client->hotel(Hotel::NL)->bundles()`: the room bundles.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): BundlesQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): BundlesQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(string|Ref|FurniResult|null $contains = null, bool|null $exclusive = null, bool|null $inShop = null, DateTimeInterface|string|null $changedSince = null): BundlesQuery` — Narrows the bundle list (`/bundles` filters); calls merge, null means "not set".
- `find(Ref|BundleResult|string $code): ?Bundle` — Like `get()`, but null when **it** is not found (404 on the root); every other failure still throws.
- `findMany(iterable<string|Ref|BundleResult> $keys): ResultMap<Bundle>` — Several at once, concurrently, deduplicated; one that is not found maps to null.
- `first(): ?BundleEntry` — The first entry, or null: exactly one request with `limit=1` (an empty page with a next cursor is refused, not followed).
- `get(Ref|BundleResult|string $code): Bundle` — The bundle by code, root first, then its relations. Throws: `NotFoundException`.
- `getMany(iterable<string|Ref|BundleResult> $keys): ResultMap<Bundle>` — Several at once, concurrently, one request per distinct code (plus relations). Throws if any is not found.
- `page(int|null $limit = null, string|null $cursor = null): Page<BundleEntry>` — Exactly one page (one request, plus its relations).
- `sortBy(BundleSort|string $sort): BundlesQuery` — Orders the list: `BundleSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<BundleEntry>` — Every entry, lazily, 200 per request as you iterate. No request until iteration starts.
- `take(int $n): BoundedBundlesQuery` — At most `n` entries: makes the list bounded, which offers `list()`.
- `with(BundleData ... $data): BundlesQuery` — Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated.
- `withoutFanOutLimit(): BundlesQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

## Clothing

### BoundedClothingQuery

The clothing.index list bounded by `take(n)`: at most `n` entries, so `list()` is offered. Each request asks for `min(remaining, 500)`; it stops as soon as it has `n` or there is no next page.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): BoundedClothingQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): BoundedClothingQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(string|null $part = null, Gender|string|null $gender = null, ?bool $colorable = null, ?bool $tradeable = null, ?bool $ltd = null, ?bool $nft = null, ?bool $rare = null, ?string $line = null, ?int $releaseYear = null, DateTimeInterface|string|null $changedSince = null): BoundedClothingQuery` — Narrows the clothing list (`/clothing` filters); calls merge, null means "not set". On a hotel context the list is that hotel's: names localized, only items it carries.
- `first(): ?ClothingEntry`
- `list(): ResultList<ClothingEntry>` — Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
- `sortBy(ClothingSort|string $sort): BoundedClothingQuery` — Orders the list: `ClothingSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream`
- `take(int $n): BoundedClothingQuery` — Another bound (replaces this one).
- `with(ClothingData ... $data): BoundedClothingQuery` — Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated.
- `withPartSets(): BoundedClothingQuery` — Each row also carries the figure sets the item grants (`ClothingSummary::$partSets`), embedded by the server in the same request. A page then costs 3 instead of 2 (cost units).
- `withoutFanOutLimit(): BoundedClothingQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### BoundedPopularClothingQuery

PopularClothingQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?PopularEntry`
- `list(): ResultList<PopularEntry>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedPopularClothingQuery` — Another bound (replaces this one).

### ClothingPartsQuery

`->clothing()->parts()`: the figure part types. Bounded (no pagination) and hotel-independent: no hotel is sent, even from a hotel context. `basePart` marks body parts that are not clothing.

Also has the methods of `Query`.

- `first(): ?ClothingPartType` — The first part type, from the same single request (the endpoint takes no limit).
- `list(): ResultList<ClothingPartType>` — Every part type (one request).

### ClothingQuery

`$client->clothing()` / `$client->hotel(Hotel::NL)->clothing()`: the wearables. Building and modifying make no request; terminals do.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): ClothingQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): ClothingQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(string|null $part = null, Gender|string|null $gender = null, ?bool $colorable = null, ?bool $tradeable = null, ?bool $ltd = null, ?bool $nft = null, ?bool $rare = null, ?string $line = null, ?int $releaseYear = null, DateTimeInterface|string|null $changedSince = null): ClothingQuery` — Narrows the clothing list (`/clothing` filters); calls merge, null means "not set". On a hotel context the list is that hotel's: names localized, only items it carries.
- `find(Ref|ClothingResult|FurniResult|string $cn): ?ClothingItem` — Like `get()`, but null when **it** is not found (404 on the root); every other failure still throws.
- `findMany(iterable<string|Ref|ClothingResult|FurniResult> $keys): ResultMap<ClothingItem>` — Several at once, concurrently, deduplicated; one that is not found maps to null.
- `first(): ?ClothingEntry` — The first entry, or null: exactly one request with `limit=1` (an empty page with a next cursor is refused, not followed).
- `get(Ref|ClothingResult|FurniResult|string $cn): ClothingItem` — The clothingItem by classname, root first, then its relations. Throws: `NotFoundException`.
- `getMany(iterable<string|Ref|ClothingResult|FurniResult> $keys): ResultMap<ClothingItem>` — Several at once, concurrently, one request per distinct classname (plus relations). Throws if any is not found.
- `page(int|null $limit = null, string|null $cursor = null): Page<ClothingEntry>` — Exactly one page (one request, plus its relations).
- `parts(): ClothingPartsQuery` — The figure part types (codes, names, wardrobe sections, which are base body parts). Hotel-independent.
- `sortBy(ClothingSort|string $sort): ClothingQuery` — Orders the list: `ClothingSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<ClothingEntry>` — Every entry, lazily, 500 per request as you iterate. No request until iteration starts.
- `take(int $n): BoundedClothingQuery` — At most `n` entries: makes the list bounded, which offers `list()`.
- `with(ClothingData ... $data): ClothingQuery` — Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated.
- `withPartSets(): ClothingQuery` — Each row also carries the figure sets the item grants (`ClothingSummary::$partSets`), embedded by the server in the same request. A page then costs 3 instead of 2 (cost units).
- `withoutFanOutLimit(): ClothingQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### ClothingStatsScope

`$client->hotel(…)->clothing()->item($cn)`: one item's wear statistics on one hotel. Getting it makes no request.

- `colors(): ColorsQuery` — Which colourways are actually worn, most worn first (cost 1).
- `popularity(): PopularityQuery` — How many own and wear it, its rank in its part type, and its trend (cost 1).
- `wearers(): WearersQuery` — A bounded sample of public players seen wearing it (at most 50; cost 1).

### ColorsQuery

`->clothing()->item($cn)->colors()`: the worn colourways, a bounded list (one request, cost 1).

Also has the methods of `Query`.

- `get(): ColorStats` — The colourways. Throws: `NotFoundException`, `DataUnavailableException`.
- `take(int $n): ColorsQuery` — At most `n` colourways (1–100; sent as `limit`). Without it the server's default (20) applies.

### HotelClothingQuery

`$client->hotel(…)->clothing()`: the hotel's wearables, and their wear statistics there, which exist on a hotel only: `item($cn)` (popularity, colourways, wearers) and `popular()`.

Also has the methods of `ClothingQuery`.

- `item(string $classname): ClothingStatsScope` — One item's statistics on this hotel. Getting it makes no request.
- `popular(): PopularClothingQuery` — The hotel's most-worn (or most-owned) items, optionally per part type (cost 2 per page).

### PopularClothingQuery

`$client->hotel(…)->clothing()->popular()`: the hotel's items by wearers (or owners), highest first, then classname. Page sizes 1–100 (default 25). Cost 2 per request.

Also has the methods of `PaginatedQuery`.

- `filter(string|null $part = null, PopularityMetric|string|null $metric = null): PopularClothingQuery` — Narrows and orders the list; calls merge, null means "not set".
- `first(): ?PopularEntry` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<PopularEntry>` — Exactly one page (one request).
- `stream(): Stream<PopularEntry>` — Every row, lazily, 100 per request as you iterate.
- `take(int $n): BoundedPopularClothingQuery` — At most `n` rows: offers `list()`.

### PopularityQuery

`->clothing()->item($cn)->popularity()`: one request, cost 1.

Also has the methods of `Query`.

- `get(): ClothingPopularity` Throws: `NotFoundException`, `DataUnavailableException`.

### WearersQuery

An item's wearer sample on one hotel: public profiles currently observed wearing it (`meta()->population`: `sampled`, `size` returned, `of` all public wearers). One bounded request, cost 1; never worn is `KnownEmpty` (`never-observed-worn`). Each row's figure is as of that player's last sighting.

Also has the methods of `Query`.

- `first(): ?Wearer` — The first wearer, or null: one request with `limit=1`.
- `list(): ResultList`
- `sortBy(WearerSort|string $sort): WearersQuery` — Orders the sample: `WearerSort::…`, or the wire form. `Random` repeats until the freshness window moves.
- `take(int $n): WearersQuery` — At most `n` wearers (1–50; sent as `limit`). Without it the server's default (20) applies.

## Crackables

### BoundedCrackablesQuery

The crackables.index list bounded by `take(n)`: at most `n` entries, so `list()` is offered. Each request asks for `min(remaining, 200)`; it stops as soon as it has `n` or there is no next page.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): BoundedCrackablesQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): BoundedCrackablesQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(string|Ref|FurniResult|null $drops = null, string|null $source = null): BoundedCrackablesQuery` — Narrows the crackable list (`/crackables` filters); calls merge, null means "not set".
- `first(): ?CrackableEntry`
- `list(): ResultList<CrackableEntry>` — Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
- `sortBy(CrackableSort|string $sort): BoundedCrackablesQuery` — Orders the list: `CrackableSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream`
- `take(int $n): BoundedCrackablesQuery` — Another bound (replaces this one).
- `with(CrackableData ... $data): BoundedCrackablesQuery` — Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated.
- `withoutFanOutLimit(): BoundedCrackablesQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### CrackablesQuery

`$client->crackables()` / `$client->hotel(Hotel::NL)->crackables()`: crackable containers and their loot.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): CrackablesQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): CrackablesQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(string|Ref|FurniResult|null $drops = null, string|null $source = null): CrackablesQuery` — Narrows the crackable list (`/crackables` filters); calls merge, null means "not set".
- `find(Ref|CrackableResult|FurniResult|string $cn): ?Crackable` — Like `get()`, but null when **it** is not found (404 on the root); every other failure still throws.
- `findMany(iterable<string|Ref|CrackableResult|FurniResult> $keys): ResultMap<Crackable>` — Several at once, concurrently, deduplicated; one that is not found maps to null.
- `first(): ?CrackableEntry` — The first entry, or null: exactly one request with `limit=1` (an empty page with a next cursor is refused, not followed).
- `get(Ref|CrackableResult|FurniResult|string $cn): Crackable` — The crackable by classname, root first, then its relations. Throws: `NotFoundException`.
- `getMany(iterable<string|Ref|CrackableResult|FurniResult> $keys): ResultMap<Crackable>` — Several at once, concurrently, one request per distinct classname (plus relations). Throws if any is not found.
- `page(int|null $limit = null, string|null $cursor = null): Page<CrackableEntry>` — Exactly one page (one request, plus its relations).
- `sortBy(CrackableSort|string $sort): CrackablesQuery` — Orders the list: `CrackableSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<CrackableEntry>` — Every entry, lazily, 200 per request as you iterate. No request until iteration starts.
- `take(int $n): BoundedCrackablesQuery` — At most `n` entries: makes the list bounded, which offers `list()`.
- `with(CrackableData ... $data): CrackablesQuery` — Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated.
- `withoutFanOutLimit(): CrackablesQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

## Decor

### RoomDecorQuery

`$client->roomDecor()`: the room decor catalogue. One request, keyless, cost 0, global (no hotel); the answer changes with the room-content generation, so cache it.

Also has the methods of `Query`.

- `get(): RoomDecor`

## Effects

### EffectsQuery

`$client->effects()`: the effect and dance catalogue, ids, libraries, kinds, whether art is held, and localized names. Bounded (one request, cost 1; the whole catalogue). On a hotel context (`$client->hotel(Hotel::NL)->effects()`) the names are localized to that hotel.

Also has the methods of `Query`.

- `filter(EffectKind|string|null $type = null, bool|null $hasArt = null): EffectsQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?Effect`
- `list(): ResultList<Effect>` — Every matching entry (one request).

## Erasures

### ErasedSubjects

The Habbos your app has recorded as erased, for the opt-in guard (`Furni::client(erasedSubjects: …)`). The SDK only asks; you keep the set (usually from `erasures()->sync()`). With it, the SDK never serves its own cached copy of an erased Habbo's `/users/{id}` resources, and `follow()` drops events naming one. Nothing else changes.

- `contains(Hotel $hotel, string $habboId): bool`
- `static fromCallable(callable(Hotel, string): bool $contains): ErasedSubjects` — Your own lookup, e.g. over a database table. An exception from it propagates: the SDK never assumes "not erased".
- `static inMemory(): InMemoryErasedSubjects` — A set held in memory (for tests and single processes).

### ErasureCursor

Where an erasure sync stands (`ErasuresQuery::sync()`): the server's keyset cursor of the page in progress (null: from the start), and the ids of that page already handled. Persist it between runs as a string; the server's cursor never expires on its own.

- `static fromString(?string $text): ?ErasureCursor` — A cursor saved by `toString()`; null when the text is not one.
- `toString(): string`

### ErasureSyncResult

One `sync()` run: how many notices the callback handled, the cursor to persist, and whether notices may have been missed.

- `resyncFrom(): ?DateTimeImmutable` — After a gap: the start for the next run (inclusive `since` at the oldest retained notice).

### ErasuresQuery

`$client->erasures()`: erasure notices (`GET /v1/erasures`), oldest first. An app that **stores** Furni.info data must delete what they list: the terms say poll at least daily and delete within 7 days, by Habbo id. A 404 on `/users/{id}` is not an erasure notice. See https://docs.furni.info/concepts/following-erasures. Opt-in: nothing in the SDK reads them unless you call this. Cost 1 per page; a publishable or secret key.

- `page(int|null $limit = null, string|null $cursor = null): array{notices: list<ErasureNotice>, nextCursor: ?string, oldestAvailable: ?DateTimeImmutable}` — One page. Throws: `ErasureRetentionExceeded`.
- `since(DateTimeInterface|string|null $since): ErasuresQuery` — Notices issued at or after this time (inclusive); null: the whole retained list (13 months).
- `stream(): Generator<int, ErasureNotice>` — Every notice from `since()` on, lazily, a page of 1000 at a time.
- `sync(callable(ErasureNotice): void $erase, ErasureCursor|null $cursor = null, int|null $limit = null): ErasureSyncResult` — Calls `$erase` once per notice not yet handled, oldest first, and moves the cursor on only after it returns. At least once: if `$erase` throws, `ErasureSyncInterrupted` carries the cursor after the last success (persist it) and your exception, and the next run starts again at that notice, so `$erase` must be idempotent (deleting what is already gone is done). The server's cursor never expires on its own, so a daily job resumes exactly. Throws: `ErasureSyncInterrupted`.

### InMemoryErasedSubjects

`ErasedSubjects::inMemory()`: add notices as you handle them.

Also has the methods of `ErasedSubjects`.

- `add(Hotel $hotel, string $habboId): InMemoryErasedSubjects`
- `addNotice(ErasureNotice $notice): InMemoryErasedSubjects`
- `contains(Hotel $hotel, string $habboId): bool`

## Events

### AttemptFinished

One **physical** attempt was dispatched and came back: with an HTTP status, or with a transport failure (`failure`, status null). Emitted once per dispatch, by the stage that makes it, so a dispatch is never counted twice: cache hits and coalesced joins emit none.

Also has the methods of `Event`.

- `static name(): string`
- `toArray(): array`

### Event

A diagnostic event: what one SDK request did. Listen with `$client->events()->listen(...)`.

- `jsonSerialize(): array`
- `static name(): string` — A stable name, e.g. `request.finished`.
- `toArray(): array<string, string|int|float|bool|null>` — The event as allowlisted scalars (the log context).

### Events

The client's diagnostic events: `$client->events()`. Shared by every context derived from the client (`hotel()`, `withProfile()`, `withCache()`, `raw()`).

- `forget(callable(Event): mixed $listener): void` — Removes a listener added with `listen()` (the same callable).
- `listen(callable(Event): mixed $listener): void` — Adds a listener for every event. Use `instanceof` to pick the ones you need.

### RepeatedRequestDetected

The opt-in repeated-request diagnostic (`RepeatedRequests`): the same uncacheable request was sent more than `threshold` times within `windowSeconds`. Usually a loop calling `find()` on the same missing item, or reading `/meta/quota` for every row.

Also has the methods of `Event`.

- `static name(): string`
- `toArray(): array`

### RequestFailed

One **logical** request ended without a usable response: the server was unreachable after the profile's retries, the wall budget ran out, an API key was missing, a 304 could not be paired with a stored copy… The exception the caller receives is named in `error`.

Also has the methods of `Event`.

- `static name(): string`
- `toArray(): array`

### RequestFinished

One **logical** request produced a response: served by the cache, answered by the server (after any retries), or shared from an identical request already in flight. It corresponds to exactly one step of the operation's `execution()` report.

Also has the methods of `Event`.

- `static name(): string`
- `retries(): int` — Retries: attempts beyond the first (0 for hits and joins).
- `toArray(): array`

### RetryScheduled

The attempt just reported is followed by another, after `waitSeconds`: a retry decision under the profile (a transport failure or gateway error, a 429 `burst`/`ip`, a 503). It is not a failure: if the retries run out, the logical request ends in `RequestFinished` with the last status, or in `RequestFailed`.

Also has the methods of `Event`.

- `static name(): string`
- `toArray(): array`

### ActivityQuery

`$client->hotel(Hotel::NL)->activity()`: the hotel ticker over public profiles, newest first, the last seven days. Cost 1 per request.

Also has the methods of `PaginatedQuery`.

- `between(DateTimeInterface|string|null $since, DateTimeInterface|string|null $until = null): ActivityQuery` — Events detected in this window (UTC, whole seconds); either bound may be null.
- `first(): ?Event` — The newest event, or null: exactly one request with `limit=1`.
- `follow(?FeedStart $start = null): Follow<Event>` — The ticker as it is written, through the hotel's `activity` feed: a blocking follower for a worker, or `poll()` for one cycle. It carries this query's `types()` as a local filter. Needs the client's feed token. See `Follow`.
- `page(int|null $limit = null, string|null $cursor = null): Page<Event>` — Exactly one page (one request), newest first.
- `sortBy(EventSort|string $sort): ActivityQuery` — Orders the list by `detected_at`: `EventSort::…`, or the wire form; the default is newest first.
- `stream(): Stream<Event>` — Every event, lazily, newest first, 200 per request as you iterate.
- `take(int $n): BoundedEventsQuery` — At most `n` events: offers `list()`.
- `types(EventType ... $types): ActivityQuery` — Only these types (calls replace); a type the feed never serves is refused before any request.

### BoundedEventsQuery

An event stream bounded by `take(n)`: at most `n` events, newest first, so `list()` is offered. Filters are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?Event`
- `list(): ResultList<Event>` — Up to `n` events, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedEventsQuery` — Another bound (replaces this one).

### BoundedSessionsQuery

SessionsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?Session`
- `list(): ResultList<Session>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedSessionsQuery` — Another bound (replaces this one).

### EventHistoryQuery

A one-type history: a user's names, mottos, levels or outfits, or a room's names. Newest first. There is no `types()`: these streams carry one type each. Cost 1 per request.

Also has the methods of `PaginatedQuery`.

- `first(): ?Event` — The newest event, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<Event>` — Exactly one page (one request), newest first.
- `since(DateTimeInterface|string $since): EventHistoryQuery` — Events detected at or after this time (UTC, whole seconds).
- `stream(): Stream<Event>` — Every event, lazily, newest first, 200 per request as you iterate.
- `take(int $n): BoundedEventsQuery` — At most `n` events: offers `list()`.
- `watch(?Watermark $since = null): EventWatch<Event>` — Catches up with new events from a stored watermark: see `EventWatch`.

### EventStreamQuery

A multi-type event stream: a user's timeline or friend, group or room events, a group's member events, or a room's owners. Newest first. `types()` narrows it to some of its own types; a type the stream never serves is refused before any request. Cost 1 per request (the timeline 2).

Also has the methods of `PaginatedQuery`.

- `first(): ?Event` — The newest event, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<Event>` — Exactly one page (one request), newest first.
- `since(DateTimeInterface|string $since): EventStreamQuery` — Events detected at or after this time (UTC, whole seconds).
- `stream(): Stream<Event>` — Every event, lazily, newest first, 200 per request as you iterate.
- `take(int $n): BoundedEventsQuery` — At most `n` events: offers `list()`.
- `types(EventType ... $types): EventStreamQuery` — Only these types (calls replace).
- `watch(?Watermark $since = null): EventWatch<Event>` — Catches up with new events from a stored watermark: see `EventWatch`.

### EventWatch

Catching up with a stream (`->watch($watermark)->poll()`): each poll walks the stream from the stored watermark, and returns the events oldest first with the next watermark.

- `poll(): EventDelta<T>` — One catch-up: every event detected since the watermark (all pages), oldest first.

### SessionsQuery

`->users()->item($id)->sessions()`: a user's online sessions, newest first. Both ends are accurate to one poll cycle. A user never in the presence set answers `not_collected` (`presence-not-tracked`). Cost 1 per request.

Also has the methods of `PaginatedQuery`.

- `between(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to = null): SessionsQuery` — Sessions in this window (UTC, whole seconds); either bound may be null.
- `first(): ?Session`
- `page(int|null $limit = null, ?string $cursor = null): Page<Session>`
- `stream(): Stream`
- `take(int $n): BoundedSessionsQuery` — At most `n` sessions: offers `list()`.

## Feeds

### FeedCheckpoint

Where a follower stands on one chain: the generation, the last consumed `seq` and its `published_at`, and the largest `max_publish_lag_s` seen (the catch-up fence's left edge across a generation change). Persist it with the effects of the batch it follows (`FeedCheckpointed`), and resume from it with `FeedStart::resume()`.

- `advancedTo(int $seq, ?DateTimeImmutable $publishedAt, int $lagSeen): FeedCheckpoint` — The same position, one batch further.
- `static fromString(?string $text): ?FeedCheckpoint` — A checkpoint saved by `toString()`; null when the text is not one (corrupt, or another version).
- `toString(): string`

### FeedPoll

One follower cycle, for cron-style callers (`Follow::poll()`): what it delivered, where it now stands, and how long to wait before the next cycle.

- `events(): list<T|EventCorrected<T>|EventRetracted>` — The events only (corrections and retractions included), without the follower's signals.

### FeedStart

Where a follower starts on a chain without a checkpoint (the start modes):

- `static earliest(): FeedStart`
- `static latest(): FeedStart`
- `static resume(FeedCheckpoint|string|null $checkpoint, ?FeedStart $otherwise = null): FeedStart` — From a saved checkpoint: a `FeedCheckpoint` or its string. A missing or corrupt one starts at `$otherwise` (latest by default), as the contract says for a corrupt checkpoint.
- `static since(DateTimeInterface|string $since): FeedStart` — Every event detected from `$since` on (the keyed log first, then the feed).

### Follow

Follows one feed chain (; FEEDS-DESIGN): `$nl->market()->events()->follow()` or `$nl->activity()->follow()`. Iterating it is a **blocking** loop for a worker (a queue worker, a daemon), never a web request; `poll()` runs one cycle and returns, for cron-style callers.

- `checkpoint(): ?FeedCheckpoint` — Where the follower stands now; null before the first cycle placed it on the chain.
- `getIterator(): Traversable`
- `maxBatchesPerCycle(int $batches): Follow` — At most this many batches per cycle (100 by default): a far-behind follower catches up over several cycles.
- `poll(): FeedPoll<T>` — One cycle (FEEDS-DESIGN): read the head, fetch the batches up to it (at most `maxBatchesPerCycle()`), recover a gap if there is one. It does not sleep: wait `nextPollSeconds` before the next call. Throws: `ConfigurationException`, `NotFoundException`.
- `stopAfter(int $events): Follow` — End the blocking loop after this many events (signals not counted): for batch jobs and tests.

## Figures

### BoundedFigureSetsQuery

FigureSetsQuery bounded by `take(n)`: at most `n` sets, so `list()` is offered. Filters are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?FigureSet`
- `list(): ResultList<FigureSet>` — Up to `n` sets, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedFigureSetsQuery` — Another bound (replaces this one).

### FigurePalettesQuery

`->figures()->palettes()`: every colour palette of the figure data (palette 1 holds the skin tones). Bounded and hotel-independent: one request, cost 1.

Also has the methods of `Query`.

- `get(int $id): ?FigurePalette` — One palette by id, from the same single request; null when the figure data has none.
- `list(): ResultList<FigurePalette>`

### FigureSetsQuery

`->figures()->sets()`: every figure set with its flags, palette, layers and the catalogue items that grant it. Hotel-independent. Page sizes 1–1000 (default 500). Cost 1 per request. A `type` the figure data does not hold is an empty list (`known_empty`, `no-match`).

Also has the methods of `PaginatedQuery`.

- `filter(string|null $type = null, Gender|string|null $gender = null): FigureSetsQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?FigureSet`
- `page(int|null $limit = null, string|null $cursor = null): Page<FigureSet>` — Exactly one page (one request).
- `stream(): Stream<FigureSet>` — Every row, lazily, a page per request as you iterate.
- `take(int $n): BoundedFigureSetsQuery` — At most `n` rows: offers `list()`.

### FiguresResource

`$client->figures()`: the keyless figure utilities. Getting the resource does nothing; `decode()` and `encode()` are action terminals and make one request each, now (through the cache, like every other terminal). Neither needs an API key, and neither sends one when the client has it.

- `decode(string $figure): DecodedFigure` — Decodes a figure string into typed parts, colours and catalogue items.
- `encode(array<int|string, string|int|list<int>> $items, Gender|string|null $gender = null, bool|null $base = null): EncodedFigure` — Encodes clothing classnames, with optional colour ids, into a figure string.
- `palettes(): FigurePalettesQuery` — Every colour palette of the figure data (palette 1 holds the skin tones): `list()`, `get($id)`. Needs an API key; hotel-independent. Getting it makes no request.
- `sets(): FigureSetsQuery` — Every figure set (`hr-828`, …) with its flags, palette, layers and the clothing items that grant it: `filter()`, `page()`, `stream()`. Needs an API key; hotel-independent. Getting it makes no request.

## Furni

### BoundedFurniQuery

The catalogue bounded by `take(n)`: at most `n` entries, so `list()` is safe and offered.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): BoundedFurniQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): BoundedFurniQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(?string $category = null, ?string $line = null, FurniType|string|null $type = null, ?bool $tradeable = null, ?bool $rare = null, ?bool $ltd = null, ?bool $nft = null, ?bool $clothing = null, ?bool $wall = null, ?bool $released = null, ?int $releaseYear = null, string|null $nameContains = null, DateTimeInterface|string|null $changedSince = null): BoundedFurniQuery` — Narrows the catalogue (`/furni` filters). Calls merge; a later non-null value wins; null means "not set" and nothing unset is ever sent. On a hotel context the catalogue is also limited to items that hotel carries (the endpoint's contract), independently of these filters.
- `first(): ?FurniEntry` — The first entry, or null: exactly one request with `limit=1`.
- `list(): ResultList<FurniEntry>` — Up to `n` entries, eagerly, in as few requests as the page cap allows. `meta()` and `response()` are the first page's; `execution()` accounts for every page and relation.
- `sortBy(FurniSort|string $sort): BoundedFurniQuery` — Orders the catalogue: `FurniSort::ReleaseDesc`, or the wire form (`'-release'`); undocumented sorts fail here.
- `stream(): Stream<FurniEntry>` — Up to `n` entries, lazily; stops at `n` without requesting a further page.
- `take(int $n): BoundedFurniQuery` — Another bound (replaces this one).
- `with(FurniData ... $data): BoundedFurniQuery` — Attach data to every entry; calls accumulate. Loaded root-first, concurrently, deduplicated.
- `withoutFanOutLimit(): BoundedFurniQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### BoundedLineQuery

One furniline's items bounded by `take(n)`.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): BoundedLineQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): BoundedLineQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `first(): ?FurniEntry`
- `list(): ResultList`
- `sortBy(LineSort|string $sort): BoundedLineQuery` — Orders the line's items (default `Release`; unknown release years sort last either way).
- `stream(): Stream`
- `take(int $n): BoundedLineQuery`
- `with(FurniData ... $data): BoundedLineQuery` — Attach data to every item; calls accumulate.
- `withoutFanOutLimit(): BoundedLineQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### BoundedLinesQuery

The furnilines bounded by `take(n)`.

Also has the methods of `PaginatedQuery`.

- `first(): ?Line`
- `list(): ResultList`
- `stream(): Stream`
- `take(int $n): BoundedLinesQuery`

### BoundedUpcomingQuery

The upcoming list bounded by `take(n)`.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): BoundedUpcomingQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): BoundedUpcomingQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(FurniType|string|null $type = null, DateTimeInterface|string|null $since = null): BoundedUpcomingQuery`
- `first(): ?FurniEntry`
- `list(): ResultList`
- `stream(): Stream`
- `take(int $n): BoundedUpcomingQuery`
- `with(FurniData ... $data): BoundedUpcomingQuery` — Attach data to every entry; calls accumulate.
- `withoutFanOutLimit(): BoundedUpcomingQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### BundleMembershipsQuery

`->furni()->item('roombg_stars')->bundles()`: every bundle that includes the item, newest first release first. Names are localized on a hotel context. The only order is fixed, so there is no `sortBy()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?BundleMembership` — The newest membership, or null: one request with `limit=1`.
- `get(): BundleMemberships` — Every membership: every page at the maximum size. An item in no bundle is an empty value with `known_empty` availability, not an error. A continuation that serves no data fails with `DataUnavailableException`; a partial list is never returned as the whole. Throws: `NotFoundException`.
- `page(int|null $limit = null, ?string $cursor = null): Page<BundleMembership>` — Exactly one page of memberships.
- `stream(): Stream<BundleMembership>` — Every membership, lazily, 200 per request.

### CatalogueWatch

Delta polling of the catalogue (`furni()->watch($since)`), the way and schema 06 prescribe: each `poll()` is one complete walk sorted by classname at 500 per request, with `changed_since` = the watermark, deduplicated by classname. It hands back the next watermark: the walk's oldest `meta.freshness.as_of` minus one catalogue refresh interval (300 s), never earlier than where it started. The client's clock is never used.

Also has the methods of `PaginatedQuery`.

- `poll(): FurniDelta` — One complete walk: every entry changed since the watermark (every entry without one).
- `since(): ?Watermark` — The watermark this watch starts from; null for a first, full walk.

### CategoriesQuery

`->furni()->categories()`: the catalogue categories with their item counts. Bounded (about 36 rows, no pagination), so `list()` is one request. On a hotel context the counts cover only the items that hotel carries.

Also has the methods of `Query`.

- `first(): ?Category` — The first category, from the same single request (the endpoint takes no limit).
- `list(): ResultList<Category>` — Every category (one request).

### FurniItemScope

One item named without fetching it: `->furni()->item('throne')`. Getting the scope, and each sub-resource scope, makes no request; the terminal at the end does.

- `bundles(): BundleMembershipsQuery` — Bundle memberships: `get()` for all of them, or `page()` / `stream()`.
- `find(): ?FurniItem` — The item, or null when it is not found (404 on the item only).
- `get(): FurniItem` — The item, with the relations requested on the query this scope came from. Throws: `NotFoundException`.
- `loot(): LootContextQuery` — The crackable context.
- `market(): FurniMarketScope` — The item's market: `get()` for its price heads (every hotel, or the context's), and, on a hotel context, `offers()` and `serials()`.
- `names(): NamesQuery` — Name, description and numeric id on every hotel (hotel-independent).
- `recipes(): RecipeContextQuery` — The crafting context; a hotel context adds valuations.
- `revision(int $revision): RevisionQuery` — One revision in full, with its diff (hotel-independent).
- `revisions(): RevisionsQuery` — The revision history (hotel-independent): `get()` for all of it, or `page()` / `stream()`.
- `similar(): SimilarQuery` — Items that resemble this one, best first, each with its reasons (1–25, default 10; cost 2). On a hotel context the ranking is price-aware and each row carries its price there. **Since 1.0.0-beta.2.**
- `visual(?int $revision = null): VisualQuery` — Render metadata (directions, states, transitions), hotel-independent; `$revision` describes that revision (default: the current one).

### FurniQuery

`$client->furni()` / `$client->hotel(Hotel::NL)->furni()`: the furni catalogue and every way into it. Building and modifying makes no request; terminals do.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): FurniQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `categories(): CategoriesQuery` — The catalogue categories with their item counts (bounded: about 36).
- `fanOutLimit(int $limit): FurniQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(?string $category = null, ?string $line = null, FurniType|string|null $type = null, ?bool $tradeable = null, ?bool $rare = null, ?bool $ltd = null, ?bool $nft = null, ?bool $clothing = null, ?bool $wall = null, ?bool $released = null, ?int $releaseYear = null, string|null $nameContains = null, DateTimeInterface|string|null $changedSince = null): FurniQuery` — Narrows the catalogue (`/furni` filters). Calls merge; a later non-null value wins; null means "not set" and nothing unset is ever sent. On a hotel context the catalogue is also limited to items that hotel carries (the endpoint's contract), independently of these filters.
- `find(Ref|FurniResult|ResolvedFurni|string $classname): ?FurniItem` — Like `get()`, but null when the **item** is not found (404 on the root). Anything else still throws: a failed relation, an outage, a missing key, a rate limit.
- `findMany(iterable<string|Ref|FurniResult|ResolvedFurni> $classnames): ResultMap<FurniItem>` — Several items by classname, concurrently, deduplicated; an item that is not found maps to null. Other failures still throw.
- `first(): ?FurniEntry` — The first entry, or null: exactly one request with `limit=1` (plus its relations).
- `get(Ref|FurniResult|ResolvedFurni|string $classname): FurniItem` — The item by exact classname: its detail, then the requested relations (concurrently, only after the item was found). A misspelt classname costs one 404 and nothing else. Throws: `NotFoundException`.
- `getMany(iterable<string|Ref|FurniResult|ResolvedFurni> $classnames): ResultMap<FurniItem>` — Several items by classname, concurrently, one request per distinct classname (plus relations). Throws if any is not found.
- `item(Ref|FurniResult|ResolvedFurni|string $classname): FurniItemScope` — An item scope: names one item without fetching it, for its sub-resources. Accepts a classname, a `Ref`, any furni result or a resolved id.
- `line(string $line): LineQuery` — The items of one furniline.
- `lines(): LinesQuery` — The furnilines with their item counts (on a hotel context, counted over that hotel's items).
- `page(int|null $limit = null, string|null $cursor = null): Page<FurniEntry>` — Exactly one page (one request, plus its relations).
- `resolve(int $id, FurniType|string|null $type = null): ResolvedFurni` — The classname a hotel's numeric furni id belongs to. Needs a hotel context, because every hotel numbers items differently: `$client->hotel(Hotel::NL)->furni()->resolve(18277)`. Throws: `\InvalidArgumentException`, `HotelContextRequiredException`, `NotFoundException`, `AmbiguousIdentifierException`.
- `search(string $text): FurniSearch` — Ranked, fuzzy search across every localization (`/furni/search`): a bounded sample, not an enumeration. On a hotel context names are localized and ranking prefers that hotel's names; results are **not** limited to items the hotel carries. Exact classnames belong in `get()`. Relations requested with `with()` carry over.
- `sortBy(FurniSort|string $sort): FurniQuery` — Orders the catalogue: `FurniSort::ReleaseDesc`, or the wire form (`'-release'`); undocumented sorts fail here.
- `stream(): Stream<FurniEntry>` — Every entry, lazily, 500 per request as you iterate. No request until iteration starts. With relations each page is enriched before its entries are yielded; an unbounded enriched stream needs `withoutFanOutLimit()`.
- `take(int $n): BoundedFurniQuery` — At most `n` entries: makes the catalogue bounded, which offers `list()`.
- `upcoming(): UpcomingQuery` — Items in the catalogue that were never released yet (never priced, never in the observed shop). Newest first.
- `watch(Watermark|string|null $since = null): CatalogueWatch` — Delta polling of the catalogue from a watermark (null: the first, full walk). Makes no request; the watch's `poll()` walks. It keeps this query's filters except `nameContains` (a renamed item would move in or out of it unseen) and `changedSince` (the watch owns it), refuses any sort but the classname (the walk's order is pinned to it), and refuses `with()`: attach data to the entries a poll returns, which bounds the fan-out to the changes.
- `with(FurniData ... $data): FurniQuery` — Attach data to every entry; calls accumulate. Loaded root-first, concurrently, deduplicated.
- `withoutFanOutLimit(): FurniQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### FurniSearch

A ranked search (`->furni()->search('troon')`): fuzzy name-to-classname discovery across every localization. It is **bounded** — the server returns up to 15 matches by default, at most 25 — so it offers `list()`, `first()` and `take(n)`, and no `page()` or `stream()`: it is a ranked sample, not a way to walk the catalogue.

Also has the methods of `Query`.

- `allowPartial(): FurniSearch` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): FurniSearch` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(FurniType|string|null $type = null): FurniSearch` — Only the search's own filter: the furni type.
- `first(): ?FurniMatch` — The best match, or null when nothing matched: exactly one request with `limit=1`.
- `list(): ResultList<FurniMatch>` — The matches, best first (one request, then relations concurrently).
- `take(int $n): FurniSearch` — At most `n` matches (1–25; sent as `limit`). Without it the server's default (15) applies.
- `with(FurniData ... $data): FurniSearch` — Attach data to every match; calls accumulate.
- `withoutFanOutLimit(): FurniSearch` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### LineQuery

`->furni()->line('rare')`: the items of one furniline, as catalogue entries. A page's `total` is the line's item count. An unknown line is `NotFoundException`.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): LineQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): LineQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `first(): ?FurniEntry`
- `page(int|null $limit = null, ?string $cursor = null): Page<FurniEntry>`
- `sortBy(LineSort|string $sort): LineQuery` — Orders the line's items (default `Release`; unknown release years sort last either way).
- `stream(): Stream`
- `take(int $n): BoundedLineQuery` — At most `n` items: offers `list()`.
- `with(FurniData ... $data): LineQuery` — Attach data to every item; calls accumulate.
- `withoutFanOutLimit(): LineQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### LinesQuery

`->furni()->lines()`: every furniline with its item count, alphabetical (the only order, so no `sortBy()`). On a hotel context the counts cover only that hotel's items. Paginated: `page()`, `stream()`, `first()`, or `take(n)->list()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?Line`
- `page(int|null $limit = null, ?string $cursor = null): Page<Line>`
- `stream(): Stream`
- `take(int $n): BoundedLinesQuery` — At most `n` lines: offers `list()`.

### LootContextQuery

`->furni()->item('seaside_c26_chest')->loot()`: the item's crackable context; names localized on a hotel context.

Also has the methods of `Query`.

- `get(): LootContext` Throws: `NotFoundException`.

### NamesQuery

`->furni()->item('throne')->names()`: the item's name, description and numeric id on every hotel. Hotel-independent: one request answers for all hotels, and no hotel is sent even from a hotel context.

Also has the methods of `Query`.

- `get(): FurniNames` Throws: `NotFoundException`.

### RecipeContextQuery

`->furni()->item('throne')->recipes()`: the item's crafting context. On a hotel context every recipe carries a valuation on that hotel and names are localized.

Also has the methods of `Query`.

- `get(): RecipeContext` Throws: `NotFoundException`.

### RevisionQuery

`->furni()->item('throne')->revision(61856)`: one revision in full, with its diff against the previous one. Hotel-independent and immutable once served.

Also has the methods of `Query`.

- `find(): ?RevisionDetail` — Like `get()`, but null when the item or revision is not found (404); other failures throw.
- `get(): RevisionDetail` Throws: `NotFoundException`.

### RevisionsQuery

`->furni()->item('throne')->revisions()`: the item's revision history, newest first. Hotel-independent (no hotel is ever sent).

Also has the methods of `PaginatedQuery`.

- `first(): ?Revision` — The newest revision, or null: one request with `limit=1`.
- `get(): RevisionHistory` — The complete history: every page at the maximum size (almost always one request). A continuation that serves no data fails with `DataUnavailableException`; a partial history is never returned as the whole. Throws: `NotFoundException`.
- `page(int|null $limit = null, ?string $cursor = null): Page<Revision>` — Exactly one page of revisions.
- `stream(): Stream<Revision>` — Every revision, lazily, 200 per request.

### SimilarQuery

`furni.similar`: `$nl->furni()->item('throne')->similar()->take(5)->list()`. Items that resemble this one by line, category, price band and what is listed alongside it, best first, each with the `reasons` it earned. A bounded list (1–25, default 10), not a page.

**Since 1.0.0-beta.2.**

Also has the methods of `Query`.

- `first(): ?SimilarItem` — The most similar item, or null when nothing is similar: one request with `limit=1`. **Since 1.0.0-beta.2.**
- `list(): ResultList<SimilarItem>` — The similar items, best first (one request). **Since 1.0.0-beta.2.**
- `take(int $n): SimilarQuery` — At most `n` items (1–25; sent as `limit`). Without it the server's default (10) applies. **Since 1.0.0-beta.2.**

### UpcomingQuery

`->furni()->upcoming()`: catalogue items that were never priced on any hotel and never seen in the observed (NL) shop — unreleased-item discovery. Newest discovery first; the order is fixed, so there is no `sortBy()`. Entries carry `discoveredAt` and `colorCount`. The endpoint publishes no total.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): UpcomingQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): UpcomingQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(FurniType|string|null $type = null, DateTimeInterface|string|null $since = null): UpcomingQuery`
- `first(): ?FurniEntry`
- `page(int|null $limit = null, ?string $cursor = null): Page<FurniEntry>`
- `stream(): Stream`
- `take(int $n): BoundedUpcomingQuery` — At most `n` entries: offers `list()`.
- `with(FurniData ... $data): UpcomingQuery` — Attach data to every entry; calls accumulate.
- `withoutFanOutLimit(): UpcomingQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### VisualQuery

`->furni()->item('rare_dragonlamp')->visual()`: render metadata (directions, states, semantic states, transitions), hotel-independent; key required, cost 1. `->visual(61856)` describes that revision. An item whose assets were never extracted answers `not_collected` (`assets-not-extracted`): the result then has no `visual`, and `meta` says why.

Also has the methods of `Query`.

- `get(): VisualResult` Throws: `NotFoundException`.

## Groups

### BoundedMembersQuery

MembersQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?GroupMember`
- `list(): ResultList<GroupMember>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedMembersQuery` — Another bound (replaces this one).

### GroupScope

One group (`->groups()->item($groupId)`): names it without fetching anything.

- `find(): ?GroupDetail` — Like `get()`, but null when the group is not known (404).
- `get(): GroupDetail` — The group, with the counts of its last complete walk (null until one exists). Throws: `NotFoundException`.
- `members(): MembersQuery`

### MembersQuery

`->groups()->item($id)->members()`: the member list. Membership is as of the last complete walk; without one the list is the members seen so far, partial (`no-complete-walk`, `total()` null).

Also has the methods of `PaginatedQuery`.

- `events(): EventStreamQuery` — The list's changes over time (groups.members.events): first sightings and removals, newest first. A removal never asserts a cause. The list's own filters and sort do not apply.
- `filter(bool|null $admin = null, bool|null $online = null): MembersQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?GroupMember` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<GroupMember>` — Exactly one page (one request).
- `sortBy(MemberSort|string $sort): MembersQuery` — Orders the list: `MemberSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<GroupMember>` — Every row, lazily, 1000 per request as you iterate.
- `take(int $n): BoundedMembersQuery` — At most `n` rows: offers `list()`.

### GroupsResource

`$client->hotel(Hotel::NL)->groups()`: the hotel's groups known to Furni.info (a group is known once a tracked member was seen in it). Getting the resource makes no request.

- `find(string $groupId): ?GroupDetail` — Like `get()`, but null when the group is not known (404).
- `get(string $groupId): GroupDetail` — One group by `group_id`. Throws: `NotFoundException`.
- `item(string $groupId): GroupScope` — One group by `group_id`, for its members. No request.
- `resolve(string $badge): ResolvedGroup` — A group badge code to its group. Throws: `NotFoundException`.
- `search(string $q): GroupSearchQuery` — Fuzzy search on a group name, ranked by the server (1–25 hits, cost 2).

## HandItems

### HandItemsQuery

`$client->handItems()`: the hand-item reference, every id the avatar render accepts as `action=crr=N` or `drk=N` (the game's own hand-item ids, 0–9999), which modes have art, and localized names. Bounded (one request, cost 1; the whole list, `id` ascending). On a hotel context (`$client->hotel(Hotel::NL)->handItems()`) the names are localized to that hotel.

Also has the methods of `Query`.

- `filter(bool|null $hasArt = null, HandMode|string|null $mode = null): HandItemsQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?HandItem`
- `list(): ResultList<HandItem>` — Every matching entry (one request).

## Hotels

### HotelsQuery

`$client->hotels()`: the nine hotels and which datasets are collected on each. Bounded and hotel-independent.

Also has the methods of `Query`.

- `allowPartial(): HotelsQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): HotelsQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `first(): ?HotelEntry`
- `get(Hotel|string $hotel): HotelEntry` — One hotel's card (`/hotels/{hotel}`): the same entry as the list's, with the same `with()`. Without `with()`, the card carries the three summary groups (`Population`, `Activity`, `Market`), sent as an explicit `include`; `with()` names exactly the groups embedded. `HotelData::Presence` costs one more unit.
- `list(): HotelList` — All nine hotels, in one request (relations included).
- `with(HotelData ... $data): HotelsQuery` — Attach data to every hotel. Calls accumulate. `Presence` is embedded by the server: no extra request.
- `withoutFanOutLimit(): HotelsQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

## Insights

### BoundedDealsQuery

DealsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?Deal`
- `list(): ResultList<Deal>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedDealsQuery` — Another bound (replaces this one).

### BoundedLeaderboardQuery

LeaderboardQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?LeaderboardEntry`
- `list(): ResultList<LeaderboardEntry>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedLeaderboardQuery` — Another bound (replaces this one).

### BoundedMoversQuery

MoversQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?Mover`
- `list(): ResultList<Mover>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedMoversQuery` — Another bound (replaces this one).

### BoundedTrendingQuery

TrendingQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?TrendingItem`
- `list(): ResultList<TrendingItem>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedTrendingQuery` — Another bound (replaces this one).

### BoundedVolumeQuery

VolumeQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?VolumeLeader`
- `list(): ResultList<VolumeLeader>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedVolumeQuery` — Another bound (replaces this one).

### DealsQuery

`$client->hotel(…)->market()->deals()`: items listed well under their recent reference price, with the inputs behind each verdict (`Deal`). Page sizes 1–200 (default 50). Cost 2 per request.

Also has the methods of `PaginatedQuery`.

- `filter(float|int|null $minDiscount = null, DealConfidence|string|null $minConfidence = null, ?string $category = null, int|null $minPrice = null, int|null $maxPrice = null): DealsQuery` — Narrows the board; calls merge, null means "not set" (the server's defaults: a discount of at least 0.2, confidence medium or better). The server answers 400 for a value out of its range.
- `first(): ?Deal` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<Deal>` — Exactly one page (one request).
- `sortBy(DealSort|string $sort): DealsQuery` — Orders the board: `DealSort::…` or the wire form; the default is the biggest discount first.
- `stream(): Stream<Deal>` — Every row, lazily, 200 per request as you iterate.
- `take(int $n): BoundedDealsQuery` — At most `n` rows: offers `list()`.

### LeaderboardQuery

One hotel leaderboard, by rank. It ranks a subset (`meta()->population` names it: fully collected public players, discovered rooms or groups, tracked wearers); each entry's `asOf` is its own observation. An empty board is `KnownEmpty` (`board-empty`). Page sizes 1–200 (default 50). Cost 2 per request.

Also has the methods of `PaginatedQuery`.

- `first(): ?LeaderboardEntry` — The top entry, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<LeaderboardEntry>` — Exactly one page (one request).
- `stream(): Stream<LeaderboardEntry>` — Every entry, lazily, 200 per request as you iterate.
- `take(int $n): BoundedLeaderboardQuery` — At most `n` entries: offers `list()`.

### MoversQuery

`$client->hotel(…)->market()->movers()`: the biggest price movers over a window, by the size of the move. Page sizes 1–200 (default 50). Cost 2 per request.

Also has the methods of `PaginatedQuery`.

- `filter(MoverWindow|string|null $window = null, MoveDirection|string|null $direction = null, int|null $minSold = null, int|null $minPrice = null): MoversQuery` — Narrows the board; calls merge, null means "not set" (the server's defaults: `24h`, both directions, at least 3 sold, at least 10 credits).
- `first(): ?Mover` — The biggest mover, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<Mover>` — Exactly one page (one request).
- `stream(): Stream<Mover>` — Every mover, lazily, 200 per request as you iterate.
- `take(int $n): BoundedMoversQuery` — At most `n` movers: offers `list()`.

### StatsQuery

`$client->hotel(…)->market()->stats()`: the hotel's headline numbers. Cost 1. `meta()->availability` is `complete: false` (`history-acquisition-unverified`) while a closed day behind the sums lacks a verified acquisition record (the sums are then lower bounds); `stale` is `stats-not-refreshed`. `meta()->credits` lists the credit texts of the archived days the sums read, available to show with them (not required).

Also has the methods of `Query`.

- `get(): MarketStats`

### TrendingQuery

`$client->hotel(…)->market()->trending()`: items whose sales velocity is rising against their own baseline, by `acceleration` descending (`TrendingItem`). Page sizes 1–200 (default 50). Cost 2 per request. Needs published sales on at least 7 of the prior 28 days. `complete: false` (`history-acquisition-unverified`) when a closed day in the 31-day input window is unverified; `known_empty` is `no-trending-items`.

Also has the methods of `PaginatedQuery`.

- `filter(float|int|null $minVelocity = null, ?string $category = null): TrendingQuery` — Narrows the board; calls merge, null means "not set" (the server's default: 1.0 sales a day).
- `first(): ?TrendingItem` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<TrendingItem>` — Exactly one page (one request).
- `stream(): Stream<TrendingItem>` — Every row, lazily, 200 per request as you iterate.
- `take(int $n): BoundedTrendingQuery` — At most `n` rows: offers `list()`.

### VolumeQuery

`$client->hotel(…)->market()->volume()`: volume leaders over a window (`VolumeLeader`), ordered by the chosen measure. Page sizes 1–200 (default 50). Cost 2 per request. `complete: false` (`history-acquisition-unverified`) when a closed day in the window is unverified; `known_empty` is `no-volume-in-window`; `stale` is `buckets-not-closed`.

Also has the methods of `PaginatedQuery`.

- `filter(MoverWindow|string|null $window = null, VolumeBy|string|null $by = null, ?string $category = null): VolumeQuery` — Narrows the board; calls merge, null means "not set" (the server's defaults: `7d`, by credits).
- `first(): ?VolumeLeader` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<VolumeLeader>` — Exactly one page (one request).
- `stream(): Stream<VolumeLeader>` — Every row, lazily, 200 per request as you iterate.
- `take(int $n): BoundedVolumeQuery` — At most `n` rows: offers `list()`.

## Leaderboards

### LeaderboardsResource

`$client->hotel(…)->leaderboards()`: the hotel's named rankings. Getting it makes no request.

- `get(Board|string $board): LeaderboardQuery` — One board. A board the server does not know is a `NotFoundException` (a string reaches boards newer than this SDK); `MostWornClothing` per part type is `mostWornClothing()`.
- `mostWornClothing(?string $part = null): LeaderboardQuery` — The most-worn clothing board, optionally for one figure part type (the only board with a part filter).

## Market

### BoundedLtdLinesQuery

market.ltd bounded by `take(n)`: at most `n` lines, so `list()` is offered.

Also has the methods of `PaginatedQuery`.

- `filter(string|Ref|FurniResult|null $classname = null, bool|null $openOnly = null): BoundedLtdLinesQuery` — Narrows the registry; calls merge, null means "not set".
- `first(): ?LtdLine`
- `list(): ResultList<LtdLine>` — Up to `n` lines, eagerly.
- `sortBy(LtdSort|string $sort): BoundedLtdLinesQuery` — Orders the registry: `LtdSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream`
- `take(int $n): BoundedLtdLinesQuery` — Another bound (replaces this one).

### BoundedMarketEventsQuery

A market log bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?MarketEvent`
- `list(): ResultList<MarketEvent>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedMarketEventsQuery` — Another bound (replaces this one).

### BoundedMarketHistoryQuery

MarketHistoryQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?HistoryPoint`
- `list(): ResultList<HistoryPoint>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedMarketHistoryQuery` — Another bound (replaces this one).

### BoundedOffersQuery

market.offers bounded by `take(n)`: at most `n` entries, so `list()` is offered.

Also has the methods of `PaginatedQuery`.

- `filter(string|Ref|FurniResult|null $classname = null, bool|null $ltd = null, int|null $serial = null, int|null $minPrice = null, int|null $maxPrice = null, DateTimeInterface|string|null $listedSince = null): BoundedOffersQuery` — Narrows the book; calls merge, null means "not set".
- `first(): ?MarketEntry`
- `list(): ResultList<MarketEntry>` — Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
- `sortBy(OfferSort|string $sort): BoundedOffersQuery` — Orders the book: `OfferSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream`
- `take(int $n): BoundedOffersQuery` — Another bound (replaces this one).

### BoundedPricesQuery

market.prices bounded by `take(n)`: at most `n` heads, so `list()` is offered.

Also has the methods of `PaginatedQuery`.

- `filter(PriceState|string|null $state = null, ?string $category = null, ?string $line = null, FurniType|string|null $type = null, ?bool $tradeable = null, ?bool $ltd = null, int|null $minPrice = null, int|null $maxPrice = null, DateTimeInterface|string|null $changedSince = null): BoundedPricesQuery` — Narrows the price heads; calls merge, null means "not set".
- `first(): ?PriceRow`
- `list(): ResultList<PriceRow>` — Up to `n` heads, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
- `sortBy(PriceSort|string $sort): BoundedPricesQuery` — Orders the heads: `PriceSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream`
- `take(int $n): BoundedPricesQuery` — Another bound (replaces this one).

### FurniMarketScope

One item's market (`->furni()->item('throne')->market()`). Getting the scope makes no request.

- `events(): ItemMarketEventsQuery` — The item's market log on the context's hotel, newest first: `page()`, `stream()`, `watch()`.
- `get(): FurniMarket` — The item's price heads: every hotel from the client, the context's hotel from a hotel context. Throws: `NotFoundException`.
- `history(): MarketHistoryQuery` — The item's market history on the context's hotel, ascending: `get()`, `page()`, `stream()`. Hourly unless you say otherwise (the server's own default is daily): `resolution(HistoryResolution::Daily)` gives Habbo's published statistics per closed day, hourly the asking prices and stock of the last 90 days.
- `offers(): ItemOffersQuery` — The item's open book on the context's hotel: `get()` for all of it, or `page()` / `stream()`.
- `serials(): SerialsQuery` — Every serial seen listed on the context's hotel (LTDs): `get()`, `page()`, `stream()`.

### ItemMarketEventsQuery

`->furni()->item($cn)->market()->events()`: one item's market log on the context's hotel (a hotel is required: from the client, the terminals throw). Cost 1 per request.

Also has the methods of `PaginatedQuery`.

- `between(DateTimeInterface|string|null $since, DateTimeInterface|string|null $until = null): ItemMarketEventsQuery` — Events detected in `[since, until)`; either end may be null.
- `first(): ?MarketEvent` — The newest event, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<MarketEvent>` — Exactly one page (one request).
- `since(DateTimeInterface|string $since): ItemMarketEventsQuery` — Events detected at or after this time (UTC, whole seconds).
- `stream(): Stream<MarketEvent>` — Every event, lazily, 200 per request as you iterate.
- `take(int $n): BoundedMarketEventsQuery` — At most `n` events: offers `list()`.
- `types(MarketEventType ... $types): ItemMarketEventsQuery` — Only these types (calls replace).
- `watch(?Watermark $since = null): EventWatch<MarketEvent>` — Catches up with new events from a stored watermark (the newest `detected_at` served minus the 120 s settling window; key events on `id`).

### ItemOffersQuery

`$client->hotel(Hotel::NL)->furni()->item('throne')->market()->offers()`: one item's open book on the context's hotel, cheapest first. It needs a hotel context; without one the terminal throws `HotelContextRequiredException` before any request.

Also has the methods of `PaginatedQuery`.

- `first(): ?MarketEntry` — The first entry (the cheapest, by default), or null: one request with `limit=1`.
- `get(): ItemBook` — The complete book: every page at 500 (almost always one request). A continuation that serves no data fails with `DataUnavailableException`; a partial book is never returned as the whole. Throws: `NotFoundException`.
- `page(int|null $limit = null, ?string $cursor = null): Page<MarketEntry>` — Exactly one page of entries.
- `sortBy(ItemOfferSort|string $sort): ItemOffersQuery` — Orders the book: `ItemOfferSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<MarketEntry>` — Every entry, lazily, 500 per request.

### LtdLinesQuery

`$client->hotel(Hotel::NL)->market()->ltd()`: the hotel's LTD registry, one line per limited edition, built only from serials seen listed on the market (lower bounds, never mint counts).

Also has the methods of `PaginatedQuery`.

- `filter(string|Ref|FurniResult|null $classname = null, bool|null $openOnly = null): LtdLinesQuery` — Narrows the registry; calls merge, null means "not set".
- `first(): ?LtdLine` — The first line, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<LtdLine>` — Exactly one page (one request).
- `snapshot(int $maxRestarts = 2): BookSnapshot<LtdLine>` — Every line from one sweep: walks every page at the maximum size and, when the sweep moved mid-walk (pages disagree on `meta.freshness.as_of`), walks again, at most `$maxRestarts` times. A restart re-reads every page, so it costs a full walk. Throws: `SnapshotUnstableException`.
- `sortBy(LtdSort|string $sort): LtdLinesQuery` — Orders the registry: `LtdSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<LtdLine>` — Every line, lazily, 200 per request as you iterate.
- `take(int $n): BoundedLtdLinesQuery` — At most `n` lines: makes the query bounded, which offers `list()`.

### MarketEventsQuery

`$client->hotel(…)->market()->events()`: the hotel's market log, newest first: item price and offer-count changes (`scrape_diff`) and listings appearing and vanishing (`sweep_diff`). Rows younger than 120 s are held back; pages younger than three days may still be corrected. Cost 2 per request.

Also has the methods of `PaginatedQuery`.

- `between(DateTimeInterface|string|null $since, DateTimeInterface|string|null $until = null): MarketEventsQuery` — Events detected in `[since, until)`; either end may be null.
- `filter(?string $classname = null): MarketEventsQuery` — One item's events only (the same rows as `->furni()->item($cn)->market()->events()`).
- `first(): ?MarketEvent` — The newest event, or null: exactly one request with `limit=1`.
- `follow(?FeedStart $start = null): Follow<MarketEvent>` — The log as it is written, through the hotel's `market_events` feed: a blocking follower for a worker, or `poll()` for one cycle. It carries this query's `types()` and `classname` as local filters. Needs the client's feed token. See `Follow`.
- `page(int|null $limit = null, string|null $cursor = null): Page<MarketEvent>` — Exactly one page (one request).
- `since(DateTimeInterface|string $since): MarketEventsQuery` — Events detected at or after this time (UTC, whole seconds).
- `sortBy(EventSort|string $sort): MarketEventsQuery` — Orders the list by `detected_at`: `EventSort::…`, or the wire form; the default is newest first.
- `stream(): Stream<MarketEvent>` — Every event, lazily, 200 per request as you iterate.
- `take(int $n): BoundedMarketEventsQuery` — At most `n` events: offers `list()`.
- `types(MarketEventType ... $types): MarketEventsQuery` — Only these types (calls replace).
- `watch(?Watermark $since = null): EventWatch<MarketEvent>` — Catches up with new events from a stored watermark (the newest `detected_at` served minus the 120 s settling window; key events on `id`).

### MarketHistoryQuery

`$nl->furni()->item('throne')->market()->history()`: one item's market history on the context's hotel, ascending. It needs a hotel context; without one the terminal throws `HotelContextRequiredException` before any request. Cost 1 per request.

Also has the methods of `PaginatedQuery`.

- `between(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to = null): MarketHistoryQuery` — An explicit window of whole days: `from` inclusive, `to` exclusive (a `DateTimeInterface`'s date, or `YYYY-MM-DD`). It overrides `period()`; either end may be null.
- `first(): ?HistoryPoint` — The oldest point of the window, or null: one request with `limit=1`.
- `get(): MarketHistory` — The whole window: every page at 2000 (usually one request). Throws: `DataUnavailableException`, `NotFoundException`.
- `page(int|null $limit = null, string|null $cursor = null): Page<HistoryPoint>` — Exactly one page (one request).
- `period(HistoryPeriod $period): MarketHistoryQuery` — The window back from now; replaces `between()`. The server's default is `Days30`.
- `resolution(HistoryResolution $resolution): MarketHistoryQuery` — The bucket size; this SDK sends `Hourly` when you do not choose (the server's default is `Daily`). `Unrecognized` is refused (`InvalidArgumentException`).
- `stream(): Stream<HistoryPoint>` — Every point, lazily, 2000 per request as you iterate.
- `take(int $n): BoundedMarketHistoryQuery` — At most `n` points: offers `list()`.

### OffersQuery

`$client->hotel(Hotel::NL)->market()->offers()`: the hotel's open book as of the latest sweep (about every seven minutes), as Habbo presents it: a `GroupEntry` per ordinary item variant and a `ListingEntry` per limited-edition copy.

Also has the methods of `PaginatedQuery`.

- `filter(string|Ref|FurniResult|null $classname = null, bool|null $ltd = null, int|null $serial = null, int|null $minPrice = null, int|null $maxPrice = null, DateTimeInterface|string|null $listedSince = null): OffersQuery` — Narrows the book; calls merge, null means "not set".
- `first(): ?MarketEntry` — The first entry, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<MarketEntry>` — Exactly one page (one request).
- `snapshot(int $maxRestarts = 2): BookSnapshot<MarketEntry>` — Every entry from one sweep: walks every page at the maximum size and, when the sweep moved mid-walk (pages disagree on `meta.freshness.as_of`), walks again, at most `$maxRestarts` times. A restart re-reads every page, so it costs a full walk. Throws: `SnapshotUnstableException`.
- `sortBy(OfferSort|string $sort): OffersQuery` — Orders the book: `OfferSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<MarketEntry>` — Every entry, lazily, 1000 per request as you iterate. Each entry's page is its own position in a live book: an entry can be seen twice or not at all across a sweep rollover.
- `take(int $n): BoundedOffersQuery` — At most `n` entries: makes the query bounded, which offers `list()`.

### PriceWatch

Delta polling of a hotel's prices (`prices()->watch($since)`), the way prescribes: each `poll()` is one complete walk sorted by classname with `changed_since` = the watermark, deduplicated by classname, and it hands back the next watermark (the walk's oldest `meta.freshness.as_of` minus 60 s). The client's clock is never used.

Also has the methods of `PaginatedQuery`.

- `expired(): ResultList<PriceRow>` — Every head that is `expired` now, in one complete walk (no watermark: an expiry keeps the head's `as_of`, so `changed_since` cannot find it). Walk it on your own schedule, or refresh in full, to drop heads that stopped being current.
- `poll(): PriceDelta` — One complete walk: every head changed since the watermark (every head without one), at 1000 per request, under one wall budget.
- `since(): ?Watermark` — The watermark this watch starts from; null for a first, full walk.

### PricesQuery

`$client->hotel(Hotel::NL)->market()->prices()`: the price head of every item ever priced on the hotel, each with its `state` and its own freshness. One walk replaces polling items one by one.

Also has the methods of `PaginatedQuery`.

- `filter(PriceState|string|null $state = null, ?string $category = null, ?string $line = null, FurniType|string|null $type = null, ?bool $tradeable = null, ?bool $ltd = null, int|null $minPrice = null, int|null $maxPrice = null, DateTimeInterface|string|null $changedSince = null): PricesQuery` — Narrows the price heads; calls merge, null means "not set".
- `first(): ?PriceRow` — The first head, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<PriceRow>` — Exactly one page (one request).
- `sortBy(PriceSort|string $sort): PricesQuery` — Orders the heads: `PriceSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<PriceRow>` — Every head, lazily, 1000 per request as you iterate. No request until iteration starts.
- `take(int $n): BoundedPricesQuery` — At most `n` heads: makes the query bounded, which offers `list()`.
- `watch(Watermark|string|null $since = null): PriceWatch` — Delta polling from a watermark (null: the first, full walk). Makes no request; the watch's `poll()` walks. It keeps this query's item filters (category, line, type, tradeable, ltd) and refuses `state`, `minPrice`, `maxPrice` and `changedSince` (a head can change in or out of those, which a delta would miss; the watch owns `changed_since`) and any sort but the classname (the walk's order is pinned to it).

### SerialsQuery

`$client->hotel(Hotel::NL)->furni()->item($cn)->market()->serials()`: every serial of an LTD seen listed on the context's hotel, with the stretch each listing was seen. Needs a hotel context.

Also has the methods of `PaginatedQuery`.

- `filter(int|null $serial = null, bool|null $open = null): SerialsQuery` — Narrows the sightings; calls merge, null means "not set".
- `first(): ?SerialSighting`
- `get(): SerialHistory` — Every sighting: every page at 1000 (almost always one request). Throws: `NotFoundException`.
- `page(int|null $limit = null, ?string $cursor = null): Page<SerialSighting>` — Exactly one page of sightings.
- `sortBy(SerialSort|string $sort): SerialsQuery` — Orders the sightings: `SerialSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<SerialSighting>` — Every sighting, lazily, 1000 per request.

### MarketResource

`$client->hotel(Hotel::NL)->market()`: the hotel's marketplace. Economies are separate per hotel, so the market exists only on a hotel context; one item's market across hotels is `->furni()->item($cn)->market()`. Getting the resource makes no request.

- `deals(): DealsQuery` — Items listed well under their recent reference price (cost 2 per page).
- `events(): MarketEventsQuery` — The hotel's market log: price and offer-count changes and listings, newest first (cost 2 per page).
- `ltd(): LtdLinesQuery` — The LTD registry: per limited line, the serials seen and what is open now.
- `movers(): MoversQuery` — The biggest price movers over a window (cost 2 per page).
- `offers(): OffersQuery` — The open offer book as of the latest sweep: groups and LTD listings.
- `prices(): PricesQuery` — Every item's price head on the hotel, with its state: `page()`, `stream()`, `watch()`.
- `stats(): StatsQuery` — The hotel's headline market numbers (cost 1).
- `trending(): TrendingQuery` — Items whose sales velocity is rising against their own baseline (cost 2 per page).
- `volume(): VolumeQuery` — Volume leaders over a window (cost 2 per page).

## Meta

### BoundedChangelogQuery

The changelog bounded by `take(n)`: at most `n` entries, so `list()` is safe and offered.

Also has the methods of `PaginatedQuery`.

- `filter(DateTimeInterface|string|null $since = null, ChangelogKind|string|null $kind = null, string|null $path = null): BoundedChangelogQuery`
- `first(): ?ChangelogEntry` — The newest entry, or null when there are none: exactly one request with `limit=1`. Throws: `UnexpectedResponseException`.
- `list(): ResultList<ChangelogEntry>` — Up to `n` entries, eagerly, in as few requests as the page cap allows. `meta()` and `response()` are the first page's; `execution()` accounts for every page.
- `stream(): Stream<ChangelogEntry>` — Up to `n` entries, lazily; stops at `n` without requesting a further page.
- `take(int $n): BoundedChangelogQuery` — Another bound (replaces this one).

### ChangelogQuery

The contract changelog, newest first: `$client->meta()->changelog()`. Keyless and free.

Also has the methods of `PaginatedQuery`.

- `filter(DateTimeInterface|string|null $since = null, ChangelogKind|string|null $kind = null, string|null $path = null): ChangelogQuery`
- `first(): ?ChangelogEntry` — The newest entry, or null when there are none: exactly one request with `limit=1`. Throws: `UnexpectedResponseException`.
- `page(int|null $limit = null, string|null $cursor = null): Page<ChangelogEntry>` — Exactly one page (one request).
- `stream(): Stream<ChangelogEntry>` — Every entry, lazily, 200 per request as you iterate. No request until iteration starts.
- `take(int $n): BoundedChangelogQuery` — At most `n` entries: makes the query bounded, which offers `list()`.

### CoverageQuery

The coverage ledger, keyless and bounded (9 hotels × ~40 datasets).

Also has the methods of `Query`.

- `filter(string|null $dataset = null, CoverageState|string|null $state = null): CoverageQuery`
- `first(): ?CoverageRow` — The first row, or null. The ledger takes no page size, so this is the first row of `list()`.
- `list(): CoverageLedger` — Every row the query describes, in one request.

### HealthQuery

`$client->meta()->health()`: public liveness. Keyless.

Also has the methods of `Query`.

- `get(): Health` — Fetches the health report (one keyless, free request).

### QuotaQuery

`$client->meta()->quota()`: the authoritative budget picture. Keyed, cost 0, never cached: every `get()` is a request. For a free local reading use `$client->rateLimits`.

Also has the methods of `Query`.

- `get(): Quota`

### MetaResource

`$client->meta()`: the platform's own status resources and contract changelog. Every method returns a scope; the request happens at the terminal (`->get()`), as everywhere in the SDK.

- `changelog(): ChangelogQuery` — The contract changelog, newest first, cursor-paginated: `page()`, `stream()`, `first()`, or `take(n)->list()`. Keyless, free.
- `health(): HealthQuery` — Public liveness: `$client->meta()->health()->get()`. Keyless, free.
- `quota(): QuotaQuery` — The authoritative budget: `$client->meta()->quota()->get()`. Keyed, cost 0, never cached.

## Presence

### BoundedPresenceHistoryQuery

PresenceHistoryQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?PresencePoint`
- `list(): ResultList<PresencePoint>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedPresenceHistoryQuery` — Another bound (replaces this one).

### PresenceHistoryQuery

`$client->hotel(Hotel::NL)->presence()->history()`: the hotel's presence series, ascending, one point per bucket, dense (an empty bucket is served with `samples` 0). Without `between()` the server serves the last 7 days by its own clock. Cost 2 per request.

Also has the methods of `PaginatedQuery`.

- `between(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to = null): PresenceHistoryQuery` — The range: `from` inclusive, `to` exclusive (UTC; a string must be RFC 3339 with `Z`). Either may be null: the server's default (7 days ago, now).
- `bucket(PresenceBucket $bucket): PresenceHistoryQuery` — The bucket width; the server's default is `FiveMinutes`.
- `first(): ?PresencePoint`
- `page(int|null $limit = null, string|null $cursor = null): Page<PresencePoint>` — Exactly one page (one request).
- `stream(): Stream<PresencePoint>` — Every point, lazily, 1000 per request as you iterate.
- `take(int $n): BoundedPresenceHistoryQuery` — At most `n` points: offers `list()`.

### PresenceScope

`$client->hotel(Hotel::NL)->presence()`: the hotel's online count now, and over time. Getting it makes no request.

- `get(): HotelPresence` — The live snapshot: navigator room floor, confirmed-online users and a capture–recapture estimate. None of them is "the number of players online"; together they bound it. `stale` (`confirmation-overdue`) is still served. Cost 1.
- `history(): PresenceHistoryQuery`

## Query base classes

### Query

The base of every query: an immutable description (context + spec). Building, copying and inspecting a query never performs I/O; only its terminal methods do.

- `estimatedCost(): CostEstimate` — What a terminal would cost, estimated without any I/O: `min` is 0 when every request could be a fresh cache hit; `basis` says whether costs are learned or default.
- `plan(): Plan` — What a terminal would do, compiled without any I/O.

### Stream

Every item a paginated query describes, fetched page by page **as you iterate** — the SDK's one lazily executing object. From `->stream()`.

- `execution(): ExecutionReport` — What the stream has done so far: one step per page fetched, with network attempts, cache hits and costs. Before iteration it is empty. Reading it never makes a request.
- `getIterator(): Generator`
- `isStarted(): bool` — Whether iteration has started (a started stream cannot be iterated again).

## Recipes

### BoundedCraftingTableQuery

One crafting table's recipes bounded by `take(n)`.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): BoundedCraftingTableQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): BoundedCraftingTableQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `first(): ?RecipeEntry`
- `list(): ResultList`
- `stream(): Stream`
- `take(int $n): BoundedCraftingTableQuery`
- `with(RecipeData ... $data): BoundedCraftingTableQuery` — Attach data to every recipe of a page (`page()`, `stream()`, `take(n)->list()`); calls accumulate.
- `withoutFanOutLimit(): BoundedCraftingTableQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### BoundedRecipeTablesQuery

The crafting tables bounded by `take(n)`.

Also has the methods of `PaginatedQuery`.

- `first(): ?RecipeTable`
- `list(): ResultList`
- `stream(): Stream`
- `take(int $n): BoundedRecipeTablesQuery`

### BoundedRecipesQuery

The recipes.index list bounded by `take(n)`: at most `n` entries, so `list()` is offered. Each request asks for `min(remaining, 500)`; it stops as soon as it has `n` or there is no next page.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): BoundedRecipesQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): BoundedRecipesQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(Ref|FurniResult|string|null $table = null, Ref|FurniResult|string|null $ingredient = null, Ref|FurniResult|string|null $output = null, DateTimeInterface|string|null $changedSince = null): BoundedRecipesQuery` — Narrows the recipe graph (`/recipes` filters); calls merge, null means "not set". Each accepts a classname, a `Ref` or a furni result.
- `first(): ?RecipeEntry`
- `list(): ResultList<RecipeEntry>` — Up to `n` entries, eagerly. `meta()` and `response()` are the first page's; `execution()` covers every page.
- `sortBy(RecipeSort|string $sort): BoundedRecipesQuery` — Orders the list: `RecipeSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream`
- `take(int $n): BoundedRecipesQuery` — Another bound (replaces this one).
- `with(RecipeData ... $data): BoundedRecipesQuery` — Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated.
- `withoutFanOutLimit(): BoundedRecipesQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### CraftingTableQuery

`->recipes()->table('bazaar_c17_colourbucket')`: one crafting table's recipes, in output order.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): CraftingTableQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): CraftingTableQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `find(): ?CraftingTable` — Like `get()`, but null when the classname is not a crafting table: a 404 on the **first** page. A failure on a later page, a 404 included, means the table could not be retrieved completely, and throws with that page's response.
- `first(): ?RecipeEntry`
- `get(): CraftingTable` — The table and all its recipes (every page). Throws: `NotFoundException`.
- `page(int|null $limit = null, ?string $cursor = null): Page<RecipeEntry>`
- `stream(): Stream`
- `take(int $n): BoundedCraftingTableQuery` — At most `n` recipes: offers `list()`.
- `with(RecipeData ... $data): CraftingTableQuery` — Attach data to every recipe of a page (`page()`, `stream()`, `take(n)->list()`); calls accumulate.
- `withoutFanOutLimit(): CraftingTableQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

### RecipeTablesQuery

`->recipes()->tables()`: the crafting tables with their recipe counts, in classname order (the only order, so no `sortBy()`). A count of 0 means the table's recipes have not been read yet.

Also has the methods of `PaginatedQuery`.

- `first(): ?RecipeTable`
- `page(int|null $limit = null, ?string $cursor = null): Page<RecipeTable>`
- `stream(): Stream`
- `take(int $n): BoundedRecipeTablesQuery` — At most `n` tables: offers `list()`.

### RecipesQuery

`$client->recipes()` / `$client->hotel(Hotel::NL)->recipes()`: the crafting graph.

Also has the methods of `PaginatedQuery`.

- `allowPartial(): RecipesQuery` — Render with whatever succeeded: a relation whose server request fails becomes `Unavailable` (with the failure attached) instead of failing the terminal. The root must still succeed, and local decisions (fan-out limit, missing key, deadline) still throw.
- `fanOutLimit(int $limit): RecipesQuery` — Raises (or lowers) the fan-out limit for this query: the most relation requests one terminal may make, continuation pages included. It is an accidental-N+1 guard, not a quota.
- `filter(Ref|FurniResult|string|null $table = null, Ref|FurniResult|string|null $ingredient = null, Ref|FurniResult|string|null $output = null, DateTimeInterface|string|null $changedSince = null): RecipesQuery` — Narrows the recipe graph (`/recipes` filters); calls merge, null means "not set". Each accepts a classname, a `Ref` or a furni result.
- `find(Ref|RecipeResult|FurniResult|string $output): ?Recipe` — Like `get()`, but null when **it** is not found (404 on the root); every other failure still throws.
- `findMany(iterable<string|Ref|RecipeResult|FurniResult> $keys): ResultMap<Recipe>` — Several at once, concurrently, deduplicated; one that is not found maps to null.
- `first(): ?RecipeEntry` — The first entry, or null: exactly one request with `limit=1` (an empty page with a next cursor is refused, not followed).
- `get(Ref|RecipeResult|FurniResult|string $output): Recipe` — The recipe by output classname, root first, then its relations. Throws: `NotFoundException`.
- `getMany(iterable<string|Ref|RecipeResult|FurniResult> $keys): ResultMap<Recipe>` — Several at once, concurrently, one request per distinct output classname (plus relations). Throws if any is not found.
- `page(int|null $limit = null, string|null $cursor = null): Page<RecipeEntry>` — Exactly one page (one request, plus its relations).
- `sortBy(RecipeSort|string $sort): RecipesQuery` — Orders the list: `RecipeSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<RecipeEntry>` — Every entry, lazily, 500 per request as you iterate. No request until iteration starts.
- `table(Ref|FurniResult|RecipeTable|string $table): CraftingTableQuery` — One crafting table's recipes: `get()` for all of them, or `page()` / `stream()`.
- `tables(): RecipeTablesQuery` — The crafting tables with their recipe counts (0 means "not read yet", not "crafts nothing").
- `take(int $n): BoundedRecipesQuery` — At most `n` entries: makes the list bounded, which offers `list()`.
- `with(RecipeData ... $data): RecipesQuery` — Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated.
- `withoutFanOutLimit(): RecipesQuery` — No fan-out limit (background jobs that knowingly enrich large or unbounded collections).

## Render

### Action

Avatar `action` tokens (09). Postures are a closed set; the arm actions that take a game id (`sig`, `crr`, `drk`) and a cycle frame (`wlk=N`) are built here from ints. Pass the results to `action(...)`, which joins them in the order given.

- `static carry(int $itemId): string` — Right arm `crr=N`: carry an item by the game's item id.
- `static drink(int $variant): string` — Right arm `drk=N`: drink an item by the game's hand-item id (as `$client->handItems()` lists it).
- `static sign(int $id): string` — Left arm `sig=N`.
- `static walkFrame(int $frame): string` — `wlk=N`: frame N of the walk cycle.

### AvatarRender

`GET /v1/render/avatar/{figure}`: an avatar from a figure string, with the official imager's vocabulary and more.

Also has the methods of `RenderUrl`.

- `action(string ... $actions): AvatarRender` — Postures and arm actions: `std` `wlk` `sit` `lay` `dance`, left arm `wav` `respect` `sig=N`, right arm `crr=N` `drk=N`; `wlk=2` selects a frame of a cycled action. `Action` has the tokens and builds the numbered ones.
- `canvas(int $pixels): AvatarRender` — A fixed square canvas in px, for uniform grids (static formats).
- `direction(int $direction): AvatarRender` — Body direction `0`–`7` (server default `2`).
- `effect(string $effect): AvatarRender` — An effect id, dotted id or library name (`dance.1`); any effect animates, so `apng`/`gif` suits it.
- `feet(int $feet): AvatarRender` — Baseline offset in px at 1× (`0`–`40`, server default `5`; the server clamps); ignored on headshots.
- `frame(int $frame): AvatarRender` — A still of one animation frame (`0`…).
- `gesture(Gesture|string $gesture): AvatarRender` — `sml` `sad` `agr` `srp` `spk` `eyb` or the pretty aliases (`smile`, `angry`, …).
- `gifAlpha(GifAlpha $alpha): AvatarRender` — `dither` (default) or `threshold`; gif only, accepted and ignored on other formats.
- `headDirection(int $direction): AvatarRender` — Independent head turn `0`–`7`; default follows the body.
- `headOnly(bool $overflow = false): AvatarRender` — The headshot crop (54×62 at 1×, a drop-in for the official imager); `overflow` grows it to include large hats and hair.
- `icon(string $part): AvatarRender` — One worn section as its 64×64 wardrobe icon (`size=icon&part=`): a name (`hair`, `chest`) or key (`hr`, `ch`).
- `skin(string $skin): AvatarRender` — A skin override: a palette id or `RRGGBB`.
- `wear(WearPiece ... $pieces): AvatarRender` — Try-on: wear these items on the avatar. A `random` colour makes the render `no-store`.

### BadgeArt

A badge's art (`GET /v1/badges/{code}/image`): keyless, cost 0, the game's own bytes. Not a render route: there is no scale and no webp, and the one option is `format` (`BadgeArtFormat`). Without it the server answers the art's own format (gif when it is a gif, png when that is the only art); a `format` the code has no art in is a 404, never a substitution. A known code while the API holds no art mirror is `503 unavailable`.

- `body(): ?string`
- `format(?BadgeArtFormat $format): BadgeArt` — Asks for one format; a code with no art in it is `not-found`.
- `url(): string`

### ClothingRender

`GET /v1/render/clothing/{classname}`: one clothing item on a mannequin, or as its wardrobe icon.

Also has the methods of `RenderUrl`.

- `action(string ... $actions): ClothingRender` — Postures and arm actions: `std` `wlk` `sit` `lay` `dance`, left arm `wav` `respect` `sig=N`, right arm `crr=N` `drk=N`; `wlk=2` selects a frame of a cycled action. `Action` has the tokens and builds the numbered ones.
- `canvas(int $pixels): ClothingRender` — A fixed square canvas in px, for uniform grids (static formats).
- `color(WearColor|string $color): ClothingRender` — `RRGGBB`, `RRGGBB-RRGGBB` or a `WearColor`; a `random` colour makes the render `no-store`.
- `direction(int $direction): ClothingRender` — Body direction `0`–`7` (server default `2`).
- `effect(string $effect): ClothingRender` — An effect id, dotted id or library name (`dance.1`); any effect animates, so `apng`/`gif` suits it.
- `feet(int $feet): ClothingRender` — Baseline offset in px at 1× (`0`–`40`, server default `5`; the server clamps); ignored on headshots.
- `frame(int $frame): ClothingRender` — A still of one animation frame (`0`…).
- `gender(Gender $gender): ClothingRender` — The mannequin body (server default `M`).
- `gesture(Gesture|string $gesture): ClothingRender` — `sml` `sad` `agr` `srp` `spk` `eyb` or the pretty aliases (`smile`, `angry`, …).
- `gifAlpha(GifAlpha $alpha): ClothingRender` — `dither` (default) or `threshold`; gif only, accepted and ignored on other formats.
- `headDirection(int $direction): ClothingRender` — Independent head turn `0`–`7`; default follows the body.
- `icon(?string $part = null): ClothingRender` — The wardrobe-grid thumbnail: the item isolated, a 64 px square. `part` (a section name or key) is required for an item spanning several sections, else `400 multipart-icon`.
- `mannequin(Mannequin $mannequin): ClothingRender`
- `skin(string $skin): ClothingRender` — A skin override: a palette id or `RRGGBB`.

### ComposedRoom

A stored RoomSpec owned by your app (ComposedRoom). The id is a digest of the canonical spec: the same spec always has the same id. `spec` is present only on `get()`.

- `raw(): array`

### ComposedRooms

`$client->composedRooms()`: rooms your app stores once and renders by a stable id. The one write surface of the render contract: creating and deleting need a **secret** key (a publishable key gets `SecretKeyRequiredException`); reading works with either. The render URLs a room carries are public: your end users never need a key.

- `create(RoomSpec $spec, ?string $customId = null, array<array-key, mixed>|null $meta = null): ComposedRoomSaved` — Stores a spec (cost 3). The documented limits are checked first (body 512 KB, 2,000 items, 500 wall items, `meta` 2 KB, `custom_id` format) and throw the same exceptions the server would. Throws: `SecretKeyRequiredException`, `QuotaExceededException`.
- `delete(string $id): void` — Removes your claim on a room. Its public render URL answers `404` only when yours was the last claim on that content-addressed room. Secret key only. Throws: `SecretKeyRequiredException`.
- `get(string $id): ComposedRoom` — One of your stored rooms, with its `spec`. `404 unknown-room` when the id is not yours (its public render URL may still work).
- `page(string|null $customId = null, int|null $limit = null, string|null $cursor = null): array{rooms: list<ComposedRoom>, nextCursor: ?string}` — Your stored rooms, newest first, without their specs.
- `stream(?string $customId = null): Generator<int, ComposedRoom>` — Every stored room (or those with this `custom_id`), lazily, 200 a page.

### FurniRender

`GET /v1/render/furni/{classname}`: one furni, a still or an animation, or the flat catalogue icon.

Also has the methods of `RenderUrl`.

- `canvas(int $pixels): FurniRender` — A fixed square canvas in px (static formats).
- `direction(int $direction): FurniRender` — `0`–`7`; an item lacking it snaps to the nearest declared direction (`X-Render-Direction`).
- `frame(int $frame): FurniRender` — Freeze one timeline tick of the chosen state; out of range is `400 frame-out-of-range`.
- `gifAlpha(GifAlpha $alpha): FurniRender`
- `icon(): FurniRender` — The flat catalogue art (`size=icon`), not a downscaled render.
- `revision(int $revision): FurniRender` — An archived revision's art (`GET /v1/furni/{classname}/revisions` lists them).
- `shadow(bool $shadow): FurniRender`
- `size(int $pixels): FurniRender` — A pixel size (server default `64`).
- `state(StateToken|string|int $state): FurniRender` — A state id, or `idle`/`active` (aliases `off`/`default`, `on`/`toggled`); anything else is `400 invalid-state`.

### HandItemRender

`GET /v1/render/hand-item/{id}`: one hand item's own art as a still image, at its native size (`@1x`) or scaled `@2x`–`@4x`, without an avatar. Formats: `webp` (the default) and `png`; there is no animation. The answer's `RenderImage::mode()`, `RenderImage::availableDirections()` and `RenderImage::availableModes()` say what was drawn and what else exists.

**Since 1.0.0-beta.4.**

Also has the methods of `RenderUrl`.

- `direction(int $direction): HandItemRender` — `0`–`7` (the server's default is `2`); exact, not snapped. **Since 1.0.0-beta.4.**
- `format(RenderFormat $format): HandItemRender` — Hand-item art is a still: `apng` and `gif` are refused (`400 unsupported-format`). **Since 1.0.0-beta.4.**
- `mode(HandMode $mode): HandItemRender` — Carry (`crr`, the server's default) or drink (`drk`) art. **Since 1.0.0-beta.4.**

### OutfitRender

`GET /v1/render/outfit?wear=`: an outfit composed from item classnames and colours on a mannequin.

Also has the methods of `RenderUrl`.

- `action(string ... $actions): OutfitRender` — Postures and arm actions: `std` `wlk` `sit` `lay` `dance`, left arm `wav` `respect` `sig=N`, right arm `crr=N` `drk=N`; `wlk=2` selects a frame of a cycled action. `Action` has the tokens and builds the numbered ones.
- `canvas(int $pixels): OutfitRender` — A fixed square canvas in px, for uniform grids (static formats).
- `direction(int $direction): OutfitRender` — Body direction `0`–`7` (server default `2`).
- `effect(string $effect): OutfitRender` — An effect id, dotted id or library name (`dance.1`); any effect animates, so `apng`/`gif` suits it.
- `feet(int $feet): OutfitRender` — Baseline offset in px at 1× (`0`–`40`, server default `5`; the server clamps); ignored on headshots.
- `frame(int $frame): OutfitRender` — A still of one animation frame (`0`…).
- `gender(Gender $gender): OutfitRender`
- `gesture(Gesture|string $gesture): OutfitRender` — `sml` `sad` `agr` `srp` `spk` `eyb` or the pretty aliases (`smile`, `angry`, …).
- `gifAlpha(GifAlpha $alpha): OutfitRender` — `dither` (default) or `threshold`; gif only, accepted and ignored on other formats.
- `headDirection(int $direction): OutfitRender` — Independent head turn `0`–`7`; default follows the body.
- `isNoStore(): bool`
- `mannequin(Mannequin $mannequin): OutfitRender`
- `skin(string $skin): OutfitRender` — A skin override: a palette id or `RRGGBB`.

### PostedRoomRender

`POST /v1/render/room`: an ad-hoc room with the spec in the body (real rooms exceed URL limits). Nothing is stored. It has a URL for its options but no image URL to embed: send it with `Render::fetch()`.

Also has the methods of `RenderUrl`.

- `body(): string`
- `crop(bool $crop): PostedRoomRender` — `false` keeps the raw canvas instead of the tight crop.
- `ticks(int $ticks): PostedRoomRender` — apng: a cap on the loop length in ticks (server clamps `1`–`240`, default `120`).

### Render

Render URLs (`/v1/render/*`). `$client->render()`, or `Render::at()` with no client at all: building a URL needs no HTTP and no API key.

- `static at(string $baseUrl = Config::DEFAULT_BASE_URL): Render` — URL builders against any API root (including its version prefix), without a client.
- `avatar(string $figure): AvatarRender`
- `badge(string $code): BadgeArt` — A badge's art (`/badges/{code}/image`): keyless; only `format` (gif or png) is an option, no scale.
- `clothing(string $classname): ClothingRender`
- `fetch(ImageUrl $render, bool $useKey = false, ?string $ifNoneMatch = null): RenderImage` — Fetches a render or a badge's art: the bytes plus the self-describing `X-Render-*` headers (`RenderImage`). Only needed to read those headers or the bytes; to show an image, put `RenderUrl::url()` in an `<img>`. Throws: `FurniApiException`.
- `fetchPath(string $pathAndQuery, bool $useKey = false, ?string $ifNoneMatch = null): RenderImage` — Fetches an image route given as a path and query string, for an image proxy that receives the request as text. Guarded: only `/render/{kind}/…` and `/badges/{code}/image` GETs relative to the API root; a scheme, host, `..`, empty or encoded-slash segment, control character or fragment is an `InvalidArgumentException`, and the request goes only to the API's own origin. The query is forwarded as given (the server validates it); POST renders are not reachable (use `postedRoom()`). Otherwise exactly `fetch()`. Throws: `\InvalidArgumentException`.
- `furni(string $classname): FurniRender`
- `handItem(int $id): HandItemRender` — One hand item's own art (what an avatar carries or drinks), without an avatar: a picker's thumbnail. Ids and the modes each has come from `$client->handItems()`. Keyless and browser-safe like every render. **Since 1.0.0-beta.4.**
- `outfit(WearPiece ... $pieces): OutfitRender`
- `part(string $type, string $partId): PartRender` — A wardrobe part icon: `part('hr', 'clothing_harajukuhair_M')` or `part('hd', 'default_180_F')`.
- `postedRoom(RoomSpec $spec): PostedRoomRender` — An ad-hoc room with the spec in a POST body (nothing stored). Send it with a fetch.
- `room(RoomSpec $spec): RoomRender` — An ad-hoc room with the spec in the URL (small scenes).
- `roomTexture(string $name): RoomTexture` — A room pattern's grayscale texture, by a name the decor catalogue lists: keyless, a plain `image/png`.
- `showcase(string $classname): ShowcaseRender` — One item presented in an auto-built room.
- `storedRoom(string $id): StoredRoomRender` — A stored room (capture or composed) by id.
- `user(string $username, Hotel $hotel): UserRender` — A live Habbo's current avatar; the hotel is required.

### RenderImage

A fetched render: the image bytes and what the server says about them (the self-describing `X-Render-*` headers of the render API), plus the validator for revalidation. Every typed accessor is null when the header was not sent for this kind of render; `header()` reads any header.

- `availableDirections(): list<int>` — `X-Available-Directions` (hand items; sent on success and on error): the directions the item has art for in the mode drawn or asked for, ascending. **Since 1.0.0-beta.4.**
- `availableModes(): list<HandMode>` — `X-Available-Modes` (hand items; sent on success and on error): the modes the item has art in at any direction. **Since 1.0.0-beta.4.**
- `availableParts(): array`
- `behavior(): ?string` — `static` `ambient` `toggle` `usage` `random` `crackable` (furni).
- `canvasOrigin(): array{int, int}|null` — `X-Render-Canvas-Origin` on a furni render of 64-px art: `[x, y]`, where in the delivered image (output pixels, so already scaled) the room point lies that the item stands on as a floor item. It is the same reference as a room render's `tileOrigin()`: to lay the image over a room render, put its top-left at `room.pixelOf(x, y, z) - canvasOrigin` (a wall item's wall point lies one scaled pixel further right). Either number may be negative, when the point lies outside the art. Null when the header was not sent: `size=32` or `icon`, a `304` answer (a `200` served from a cache does carry it), or a render that does not place its image. **Since 1.0.0-beta.4.**
- `direction(): ?int` — Direction used after snapping to a declared one.
- `directions(): array`
- `format(): ?string` — `X-Render-Format`: `webp`, `png`, `apng` or `gif`.
- `frames(): ?int`
- `gifAlpha(): ?string` — `dither` or `threshold` on gif.
- `hasAnimation(): ?bool` — The subject has animation at all (furni).
- `header(string $name): ?string`
- `hotel(): ?string` — The hotel a user render resolved the name on.
- `isAnimated(): ?bool` — This response *is* animated (a static subject asked as `apng` is a single frame: false).
- `isTruncated(): ?bool` — apng rooms: the output budget cut the loop short.
- `loopTicks(): ?int`
- `mode(): ?HandMode` — `X-Render-Mode` (hand items): the mode drawn, `crr` (carry) or `drk` (drink). @since 1.0.0-beta.4 **Since 1.0.0-beta.4.**
- `notice(): ?string` — A human hint, such as to use apng for true alpha.
- `part(): ?string` — The section an icon render drew (`hr`, `ch`, …).
- `periodTicks(): ?int` — apng rooms: the scene's natural period in ticks.
- `pixelOf(int $x, int $y, int|float $z = 0): array{int, int}|null` — The pixel of a room point: `origin + ((x−y)·32, (x+y)·16 − z·32)·scale`.
- `roomSize(): ?array`
- `scale(): ?int` — Effective scale after the server's clamping.
- `semanticStates(): array`
- `stateResolved(): ?int` — The numeric state a semantic token (`active`) resolved to.
- `states(): array`
- `tileOrigin(): ?array`
- `warnings(): array`

### RenderUrl

A render URL under construction. Immutable: every setter returns a copy, and `url()` produces the canonical form: `{base}/render/{kind}/{id}[@Nx].{ext}?options`, the extension always explicit (default `webp`), `@1x` omitted, options sorted by name, nothing emitted for a default you did not set. No request is made and no API key is involved: renders are keyless. Use the URL in an `<img src>`, or fetch it with `Render::fetch()`.

- `body(): ?string` — The request body (POST routes only; null for every URL-only render).
- `cacheBuster(string|int $value): RenderUrl` — An opt-in throwaway `cb=` to bypass a stale edge copy while editing. The server ignores it entirely (it only changes the URL a cache keys on): drop it from the URL you publish.
- `format(RenderFormat $format): RenderUrl`
- `isNoStore(): bool` — True when the server will answer `no-store`: a `random` colour makes every request a fresh render.
- `scale(int $scale): RenderUrl` — `@1x`–`@4x`, nearest-neighbour. Above 4 the server clamps to 4 and echoes the effective value in `X-Render-Scale`.
- `url(): string`

### RoomRender

`GET /v1/render/room?spec=`: an ad-hoc room, the spec riding in the URL as base64url JSON. Fine for small scenes: `urlLength()` tells you when to use `PostedRoomRender` (POST) instead.

Also has the methods of `RenderUrl`.

- `crop(bool $crop): RoomRender` — `false` keeps the raw canvas instead of the tight crop.
- `ticks(int $ticks): RoomRender` — apng: a cap on the loop length in ticks (server clamps `1`–`240`, default `120`).
- `urlLength(): int`

### RoomTexture

A room pattern texture (`GET /v1/render/room/textures/{name}.png`): the flat grayscale bitmap behind a floor pattern, a wallpaper pattern or a landscape layer, for clients that tint it themselves with the catalogue's `hex`. Keyless, cost 0, `image/png` unmodified. Not a render route: there is no scale and no format.

- `body(): ?string`
- `url(): string`

### AreaHide

A room-hider rectangle: the hidden section is not rendered.

- `static fromArray(array $a): AreaHide`
- `toArray(): array`

### FloorItem

A floor furni in a `RoomSpec`. Only the fields you set are sent; the server applies the defaults.

- `static fromArray(array $a): FloorItem`
- `toArray(): array`

### RoomSpec

The document every room render mode consumes (RoomSpec). Immutable: each `with…` returns a copy. Only what you set is sent, so the server's defaults and canonicalisation decide the stored identity (the SDK never computes a composed room's id).

- `static fromArray(array<array-key, mixed> $a): RoomSpec` — From a decoded document, such as a composed room's `spec`. Fields this version does not model are kept in `extra`.
- `static plan(array|string $rows): RoomSpec`
- `toArray(): array`
- `toJson(): string`
- `withAreaHide(AreaHide ... $hides): RoomSpec`
- `withDecor(?string $floor = null, ?string $wallpaper = null, ?string $landscape = null): RoomSpec` — Official ids as the wire sends them; `"0"`, `"0.0"` and empty are the defaults.
- `withDoor(int $x, int $y): RoomSpec`
- `withFloorThickness(int|float $thickness): RoomSpec`
- `withItem(FloorItem ... $items): RoomSpec`
- `withScale32(bool $scale32 = true): RoomSpec`
- `withStack(RoomStack ... $stacks): RoomSpec` — Stacks the server places: each item rests on the highest point under its footprint, so you never work out a height. Heights are frozen when a composed room is created. See `RoomStack`. **Since 1.0.0-beta.5.**
- `withWallHeight(int|float|null $height): RoomSpec` — Fixed wall height in z units; `null` sends an explicit `null` (automatic).
- `withWallItem(WallItem ... $items): RoomSpec`
- `withWalls(?bool $hidden = null, int|float|null $thickness = null): RoomSpec`

### RoomStack

A stack the server places on one tile of a `RoomSpec`: furni listed bottom first, each resting on the highest point under its footprint (the plan's tile height and whatever lies there before it).

**Since 1.0.0-beta.5.**

- `static at(int $x, int $y, ?int $dir = null): RoomStack` — An empty stack on a tile; add its furni, bottom first, with `with()`. **Since 1.0.0-beta.5.**
- `static fromArray(array $a): RoomStack` **Since 1.0.0-beta.5.**
- `toArray(): array` **Since 1.0.0-beta.5.**
- `with(StackItem|string ... $items): RoomStack` — The stack with these items put on top of it (a classname, or a `StackItem` for a state, direction or flag). **Since 1.0.0-beta.5.**

### StackItem

One item of a `RoomStack` when a bare classname is not enough. Only the fields you set are sent. It has no `x`, `y` or `z`: the server places it on the stack's tile and works out its height.

**Since 1.0.0-beta.5.**

- `static fromArray(array $a): StackItem` **Since 1.0.0-beta.5.**
- `toArray(): array` **Since 1.0.0-beta.5.**

### WallItem

A wall item in a `RoomSpec`.

- `static fromArray(array $a): WallItem`
- `toArray(): array`

### ShowcaseRender

`GET /v1/render/furni/{classname}/room`: one item presented in an auto-built room. The URL is the whole scene. Numeric options are **clamped** by the server (not rejected), so they pass through unchanged; classname options are validated by the server (`422 unknown-floor`/`unknown-wall`).

Also has the methods of `RenderUrl`.

- `crop(bool $crop): ShowcaseRender` — `false` keeps the raw canvas.
- `direction(int $direction): ShowcaseRender` — Hero direction `0`–`7`; `2`/`6` swap the footprint and the room resizes with it.
- `floor(string $classname, ?string $state = null): ShowcaseRender` — Ground-cover furni tiled across the floor; `state` is its state.
- `pad(int $tiles): ShowcaseRender` — A ring of tiles around the hero's footprint (server clamps `1`–`5`, default `1`).
- `state(string $state): ShowcaseRender` — The hero's state as the wire sends it.
- `ticks(int $ticks): ShowcaseRender` — apng: a cap on the loop length in ticks (server clamps `1`–`240`, default `120`).
- `wall(string $classname, ?string $state = null, ?int $width = null, int|float|null $height = null, int|float|null $lift = null): ShowcaseRender` — Wall furni auto-fitted along both walls. `width` (px at 1×, server clamps `8`–`512`) overrides the spacing, `height` (px, `-512`–`512`) nudges it (positive sinks), `lift` (tiles, `0`–`10`) raises it.
- `walls(bool $show): ShowcaseRender` — `false` hides the walls entirely (a floor-only diorama; wall dressing is skipped).

### UserRender

`GET /v1/render/user/{username}?hotel=`: a live Habbo's current avatar, with every avatar option. The subject is resolved at request time, so the same URL can yield new pixels when the player changes outfit (cache `max-age` is one hour). The hotel is required: names are not unique across hotels.

Also has the methods of `RenderUrl`.

- `action(string ... $actions): UserRender` — Postures and arm actions: `std` `wlk` `sit` `lay` `dance`, left arm `wav` `respect` `sig=N`, right arm `crr=N` `drk=N`; `wlk=2` selects a frame of a cycled action. `Action` has the tokens and builds the numbered ones.
- `canvas(int $pixels): UserRender` — A fixed square canvas in px, for uniform grids (static formats).
- `direction(int $direction): UserRender` — Body direction `0`–`7` (server default `2`).
- `effect(string $effect): UserRender` — An effect id, dotted id or library name (`dance.1`); any effect animates, so `apng`/`gif` suits it.
- `feet(int $feet): UserRender` — Baseline offset in px at 1× (`0`–`40`, server default `5`; the server clamps); ignored on headshots.
- `frame(int $frame): UserRender` — A still of one animation frame (`0`…).
- `gesture(Gesture|string $gesture): UserRender` — `sml` `sad` `agr` `srp` `spk` `eyb` or the pretty aliases (`smile`, `angry`, …).
- `gifAlpha(GifAlpha $alpha): UserRender` — `dither` (default) or `threshold`; gif only, accepted and ignored on other formats.
- `headDirection(int $direction): UserRender` — Independent head turn `0`–`7`; default follows the body.
- `headOnly(bool $overflow = false): UserRender`
- `icon(string $part): UserRender`
- `skin(string $skin): UserRender` — A skin override: a palette id or `RRGGBB`.
- `wear(WearPiece ... $pieces): UserRender`

### WearPiece

One piece of the `wear` grammar: `classname[@part][:color]`. A bare classname wears the whole item; `@part` targets one section by name (`chest`, `hair`, …) or key (`ch`, `hr`, …).

- `isRandom(): bool` — A `random` colour makes the render `no-store` and different on every request.

## Rooms

### BoundedRatingsQuery

RatingsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?RatingPoint`
- `list(): ResultList<RatingPoint>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedRatingsQuery` — Another bound (replaces this one).

### RatingsQuery

`->rooms()->item($id)->ratings()`: the room's rating at each weekly sample, oldest first. A lost room (its detail answers `NotFoundException`) keeps its history here.

Also has the methods of `PaginatedQuery`.

- `between(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to = null): RatingsQuery` — The samples taken between two days, both inclusive; either bound may be null (unbounded).
- `first(): ?RatingPoint` — The oldest sample in the window, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<RatingPoint>` — Exactly one page (one request).
- `stream(): Stream<RatingPoint>` — Every sample, lazily, 520 per request as you iterate.
- `take(int $n): BoundedRatingsQuery` — At most `n` samples: offers `list()`.

### RoomScope

One room (`->rooms()->item($roomId)`): names it without fetching anything. Takes the canonical `room_id`; a numeric id goes through `->rooms()->resolve(numericId: …)`.

- `find(): ?RoomDetail` — Like `get()`, but null when no current record is held (404).
- `get(): RoomDetail` — The room, its owner's card and its rename summary. Throws: `NotFoundException`.
- `names(): EventHistoryQuery` — The room's confirmed renames (kept after the room is lost).
- `owners(): EventStreamQuery` — The room's owner changes: acquired and lost (kept after the room is lost).
- `ratings(): RatingsQuery`

### RoomsResource

`$client->hotel(Hotel::NL)->rooms()`: the hotel's rooms. No occupancy or visitor information, ever. Getting the resource makes no request.

- `find(string $roomId): ?RoomDetail` — Like `get()`, but null when no current record is held (404).
- `get(string $roomId): RoomDetail` — One room by `room_id`. Throws: `NotFoundException`.
- `item(string $roomId): RoomScope` — One room by `room_id`, for its ratings. No request.
- `resolve(int $numericId): ResolvedRoom` — The numeric id the game client and navigator show, to its room. A room Furni.info does not hold is looked up live at Habbo (higher cost, `answeredLive()` true). Throws: `NotFoundException`.
- `search(string $q): RoomSearchQuery` — Fuzzy search on a room name, ranked by the server (1–25 hits, cost 2).

## Search

### BadgeSearchQuery

`badges.search`: `$client->badges()->search('login')->take(10)->list()`. Fuzzy, ranked discovery of badges by any hotel's name or by code; a ranked sample, not an enumeration, so there is no page and no stream (walk the whole set with `$client->badges()->stream()`).

**Since 1.0.0-beta.2.**

Also has the methods of `Query`.

- `first(): ?BadgeSearchHit` — The best hit, or null when nothing matched: one request with `limit=1`. **Since 1.0.0-beta.2.**
- `list(): ResultList<BadgeSearchHit>` — The hits, best first, in the server's ranking (one request). Up to 15 unless `take()` says otherwise. **Since 1.0.0-beta.2.**
- `take(int $n): BadgeSearchQuery` — At most `n` hits (1–25; sent as `limit`). Without it the server's default (10) applies. **Since 1.0.0-beta.2.**

### GroupSearchQuery

`groups.search`: `$nl->groups()->search('guild')->filter(type: GroupType::Closed)->first()`.

Also has the methods of `Query`.

- `filter(GroupType|string|null $type = null): GroupSearchQuery` — Narrows the search; calls merge, null means "not set".
- `first(): ?GroupSearchHit` — The best hit, or null when nothing matched: one request with `limit=1`.
- `list(): ResultList<GroupSearchHit>` — The hits, best first, in the server's ranking (one request).
- `take(int $n): GroupSearchQuery` — At most `n` hits (1–25; sent as `limit`). Without it the server's default (10) applies.

### HotelSearchQuery

`hotels.search`: one call for a search box, `$nl->search('ana')->get()`. The best few matches of each kind (users, groups, rooms, furni, badges) for one hotel, grouped by kind. It replaces up to five requests with one, never costs more than the dearest kind's own search plus one (1 to 3), and is the way to fill a search box; the per-kind searches stay the way to see more.

**Since 1.0.0-beta.2.**

Also has the methods of `Query`.

- `get(): HotelSearch` — The answer: one request. Throws: `InvalidParameterException`, `TemporarilyUnavailableException`. **Since 1.0.0-beta.2.**
- `take(int $n): HotelSearchQuery` — At most `n` hits per kind (1–10; sent as `limit`). Without it the server's default (5) applies. **Since 1.0.0-beta.2.**
- `types(SearchKind ... $kinds): HotelSearchQuery` — Only these kinds (the default is all five). Calls replace each other; duplicates are ignored and the order does not matter. **Since 1.0.0-beta.2.**

### RoomSearchQuery

`rooms.search`: `$nl->rooms()->search('museum')->filter(category: 'Kunst')->list()`.

Also has the methods of `Query`.

- `filter(string|null $category = null): RoomSearchQuery` — Narrows the search; calls merge, null means "not set".
- `first(): ?RoomSearchHit` — The best hit, or null when nothing matched: one request with `limit=1`.
- `list(): ResultList<RoomSearchHit>` — The hits, best first, in the server's ranking (one request).
- `take(int $n): RoomSearchQuery` — At most `n` hits (1–25; sent as `limit`). Without it the server's default (10) applies.

### UserSearchQuery

`users.search`: `$nl->users()->search('pixel')->filter(formerNames: false)->take(10)->list()`.

Also has the methods of `Query`.

- `filter(bool|null $formerNames = null): UserSearchQuery` — Narrows the search; calls merge, null means "not set".
- `first(): ?UserSearchHit` — The best hit, or null when nothing matched: one request with `limit=1`.
- `list(): ResultList<UserSearchHit>` — The hits, best first, in the server's ranking (one request).
- `take(int $n): UserSearchQuery` — At most `n` hits (1–25; sent as `limit`). Without it the server's default (10) applies.

## Shop

### BoundedShopHistoryQuery

ShopHistoryQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?ShopPresenceInterval`
- `list(): ResultList<ShopPresenceInterval>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedShopHistoryQuery` — Another bound (replaces this one).

### BoundedShopLimitedQuery

ShopLimitedQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?ShopLimited`
- `list(): ResultList<ShopLimited>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedShopLimitedQuery` — Another bound (replaces this one).

### BoundedShopOffersQuery

ShopOffersQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?ShopOffer`
- `list(): ResultList<ShopOffer>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedShopOffersQuery` — Another bound (replaces this one).

### ShopHistoryQuery

`->shop()->history($classname)`: when an item appeared in and left the catalogue, at what price, since collection began (2026-05-01; intermittent before 2026-08-04). The key is the furni's classname, and an offer selling several furni shows up under each (`amount` says how many of it). Never listed is `known_empty` (`never-in-shop-since-tracking`).

Also has the methods of `PaginatedQuery`.

- `filter(bool|null $open = null): ShopHistoryQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?ShopPresenceInterval` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<ShopPresenceInterval>` — Exactly one page (one request).
- `sortBy(ShopHistorySort|string $sort): ShopHistoryQuery` — Orders the list: `ShopHistorySort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<ShopPresenceInterval>` — Every row, lazily, 200 per request as you iterate.
- `take(int $n): BoundedShopHistoryQuery` — At most `n` rows: offers `list()`.

### ShopLimitedQuery

`->shop()->limited()`: limited-edition offers in the catalogue, with counters as of the last observation (up to six hours old: a sell-out inside the window shows the previous count). None is `known_empty` (`no-limited-offers`).

Also has the methods of `PaginatedQuery`.

- `first(): ?ShopLimited` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<ShopLimited>` — Exactly one page (one request).
- `sortBy(ShopLimitedSort|string $sort): ShopLimitedQuery` — Orders the list: `ShopLimitedSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<ShopLimited>` — Every row, lazily, 500 per request as you iterate.
- `take(int $n): BoundedShopLimitedQuery` — At most `n` rows: offers `list()`.

### ShopOffersQuery

`->shop()->offers()`: purchasable offers as last observed (NL; six-hourly, so an offer added and removed between two observations is never seen). No match is `known_empty` (`no-offers-match`).

Also has the methods of `PaginatedQuery`.

- `filter(string|null $classname = null, ShopCurrency|string|null $currency = null, int|null $club = null, ?bool $limited = null, int|null $pageId = null): ShopOffersQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?ShopOffer` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<ShopOffer>` — Exactly one page (one request).
- `sortBy(ShopOfferSort|string $sort): ShopOffersQuery` — Orders the list: `ShopOfferSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<ShopOffer>` — Every row, lazily, 500 per request as you iterate.
- `take(int $n): BoundedShopOffersQuery` — At most `n` rows: offers `list()`.

### ShopPageQuery

`->shop()->page($id)`: one catalogue page with its offers, from the latest publication. Cost 1.

Also has the methods of `Query`.

- `get(): ShopPageDetail` Throws: `NotFoundException`, `DataUnavailableException`.

### ShopPagesQuery

`->shop()->pages()`: the catalogue page tree as last observed (NL). Cost 1.

Also has the methods of `Query`.

- `flat(): ShopPagesQuery` — A flat list with `parentId` instead of nesting (it is flat anyway while the catalogue index is not archived).
- `get(): ShopPages` Throws: `DataUnavailableException`.

### ShopResource

`$client->hotel(…)->shop()`: the in-game catalogue as last observed. Only NL is observed; on any other hotel every query throws `DataUnavailableException` (`hotel-shop-not-collected`). Observations are six-hourly (`batch`).

- `history(string $classname): ShopHistoryQuery` — The item's presence intervals; `$classname` is required by the contract.
- `limited(): ShopLimitedQuery`
- `offers(): ShopOffersQuery`
- `page(int $id): ShopPageQuery` — One page with its offers, by a page id of the latest publication.
- `pages(): ShopPagesQuery` — The page tree. Page ids belong to one publication: keep them with `publicationObservedAt`.

## Users

### BoundedFriendsQuery

FriendsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?FriendEntry`
- `list(): ResultList<FriendEntry>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedFriendsQuery` — Another bound (replaces this one).

### BoundedUserAchievementsQuery

UserAchievementsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?UserAchievement`
- `list(): ResultList<UserAchievement>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedUserAchievementsQuery` — Another bound (replaces this one).

### BoundedUserBadgesQuery

UserBadgesQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?UserBadge`
- `list(): ResultList<UserBadge>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedUserBadgesQuery` — Another bound (replaces this one).

### BoundedUserGroupsQuery

UserGroupsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?GroupMembership`
- `list(): ResultList<GroupMembership>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedUserGroupsQuery` — Another bound (replaces this one).

### BoundedUserRoomsQuery

UserRoomsQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?RoomSummary`
- `list(): ResultList<RoomSummary>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedUserRoomsQuery` — Another bound (replaces this one).

### BoundedWardrobeQuery

WardrobeQuery bounded by `take(n)`: at most `n` rows, so `list()` is offered. Filters and sorts are set before `take()`.

Also has the methods of `PaginatedQuery`.

- `first(): ?WardrobeItem`
- `list(): ResultList<WardrobeItem>` — Up to `n` rows, eagerly.
- `stream(): Stream`
- `take(int $n): BoundedWardrobeQuery` — Another bound (replaces this one).

### FriendsQuery

`->users()->item($id)->friends()`: the friend list as Habbo publishes it.

Also has the methods of `PaginatedQuery`.

- `events(): EventStreamQuery` — The list's changes over time (users.friends.events): first sightings and removals, newest first. A removal never asserts a cause. The list's own filters and sort do not apply.
- `filter(bool|null $online = null): FriendsQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?FriendEntry` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<FriendEntry>` — Exactly one page (one request).
- `sortBy(FriendSort|string $sort): FriendsQuery` — Orders the list: `FriendSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<FriendEntry>` — Every row, lazily, 500 per request as you iterate.
- `take(int $n): BoundedFriendsQuery` — At most `n` rows: offers `list()`.

### OutfitQuery

`->users()->item($id)->outfit()`: the current figure, decoded and valued on the hotel. Cost 1.

Also has the methods of `Query`.

- `get(): Outfit` Throws: `NotFoundException`, `PrivateProfileException`.

### PresenceQuery

`->users()->item($id)->presence()`: online now, last seen online, current session. The cheap poll target (no card). Cost 1.

Also has the methods of `Query`.

- `get(): UserPresence` Throws: `NotFoundException`, `PrivateProfileException`.

### UserAchievementsQuery

`->users()->item($id)->achievements()`: the user's progress per achievement. `get()` walks every page and keeps `totalScore`. Most users answer `not_collected` (`achievements-not-collected`), which throws `DataUnavailableException`; never read it as zero progress.

Also has the methods of `PaginatedQuery`.

- `filter(string|null $category = null): UserAchievementsQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?UserAchievement` — The first row, or null: exactly one request with `limit=1`.
- `get(): UserAchievements` — Every achievement with progress, and the total score: every page at 300 (usually one request). Throws: `DataUnavailableException`, `PrivateProfileException`.
- `page(int|null $limit = null, string|null $cursor = null): Page<UserAchievement>` — Exactly one page (one request).
- `sortBy(UserAchievementSort|string $sort): UserAchievementsQuery` — Orders the list: `UserAchievementSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<UserAchievement>` — Every row, lazily, 300 per request as you iterate.
- `take(int $n): BoundedUserAchievementsQuery` — At most `n` rows: offers `list()`.

### UserBadgesQuery

`->users()->item($id)->badges()`: the user's badges, named on the hotel. `not_collected` (`badges-not-collected`) throws `DataUnavailableException`; `PrivateProfileException` for a private user.

Also has the methods of `PaginatedQuery`.

- `filter(bool|null $achievement = null, RarityTier|string|null $rarity = null): UserBadgesQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?UserBadge` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<UserBadge>` — Exactly one page (one request).
- `sortBy(UserBadgeSort|string $sort): UserBadgesQuery` — Orders the list: `UserBadgeSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<UserBadge>` — Every row, lazily, 500 per request as you iterate.
- `take(int $n): BoundedUserBadgesQuery` — At most `n` rows: offers `list()`.

### UserGroupsQuery

`->users()->item($id)->groups()`: the user's group memberships. Known only from group walks when the user's own list was never pulled: partial, `total()` null (`own-list-not-collected`).

Also has the methods of `PaginatedQuery`.

- `events(): EventStreamQuery` — The list's changes over time (users.groups.events): first sightings and removals, newest first. A removal never asserts a cause. The list's own filters and sort do not apply.
- `filter(bool|null $admin = null): UserGroupsQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?GroupMembership` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<GroupMembership>` — Exactly one page (one request).
- `sortBy(UserGroupSort|string $sort): UserGroupsQuery` — Orders the list: `UserGroupSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<GroupMembership>` — Every row, lazily, 200 per request as you iterate.
- `take(int $n): BoundedUserGroupsQuery` — At most `n` rows: offers `list()`.

### UserRoomsQuery

`->users()->item($id)->rooms()`: the rooms the user owns. Known only for users collected in depth: `not_collected` (`rooms-not-collected`) throws `DataUnavailableException`, never "no rooms".

Also has the methods of `PaginatedQuery`.

- `events(): EventStreamQuery` — The list's changes over time (users.rooms.events): first sightings and removals, newest first. A removal never asserts a cause. The list's own filters and sort do not apply.
- `first(): ?RoomSummary` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<RoomSummary>` — Exactly one page (one request).
- `sortBy(UserRoomSort|string $sort): UserRoomsQuery` — Orders the list: `UserRoomSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<RoomSummary>` — Every row, lazily, 200 per request as you iterate.
- `take(int $n): BoundedUserRoomsQuery` — At most `n` rows: offers `list()`.

### UserScope

One user (`->users()->item($habboId)`): names the user without fetching anything. The id is opaque; the hotel is the context's, and an id of another hotel is the server's 400.

- `achievements(): UserAchievementsQuery`
- `badges(): UserBadgesQuery`
- `find(): ?UserProfile` — Like `get()`, but null when there is no such user (404).
- `friends(): FriendsQuery`
- `get(): UserProfile` — The profile: the card, and the deep groups where collected (`groupState()` says why one is null). Throws: `NotFoundException`.
- `groups(): UserGroupsQuery`
- `levels(): EventHistoryQuery` — The user's level-ups (where the profile is collected).
- `mottos(): EventHistoryQuery` — The user's confirmed motto changes.
- `names(): EventHistoryQuery` — The user's confirmed renames.
- `outfit(): OutfitQuery`
- `outfits(): EventHistoryQuery` — The user's confirmed outfit changes, both figures decoded.
- `presence(): PresenceQuery`
- `rooms(): UserRoomsQuery`
- `sessions(): SessionsQuery` — The user's online sessions.
- `timeline(): EventStreamQuery` — The user's unified timeline over every per-user stream: `types()`, `since()`, `watch()`. Cost 2 per request.
- `wardrobe(): WardrobeQuery`

### WardrobeQuery

`->users()->item($id)->wardrobe()`: everything the user was seen wearing, with first sightings. A ledger: items since sold stay listed. `PrivateProfileException` for a private user.

Also has the methods of `PaginatedQuery`.

- `filter(string|null $part = null, bool|null $wornNow = null): WardrobeQuery` — Narrows the list; calls merge, null means "not set".
- `first(): ?WardrobeItem` — The first row, or null: exactly one request with `limit=1`.
- `page(int|null $limit = null, string|null $cursor = null): Page<WardrobeItem>` — Exactly one page (one request).
- `sortBy(WardrobeSort|string $sort): WardrobeQuery` — Orders the list: `WardrobeSort::…`, or the wire form; undocumented sorts fail here.
- `stream(): Stream<WardrobeItem>` — Every row, lazily, 500 per request as you iterate.
- `take(int $n): BoundedWardrobeQuery` — At most `n` rows: offers `list()`.

### UsersResource

`$client->hotel(Hotel::NL)->users()`: the hotel's users. Users are per hotel, so this exists on a hotel context only. Getting the resource makes no request.

- `find(string $name): ?ResolvedUser` — Like `resolve()`, but null when no user has that current name (404).
- `item(string $habboId): UserScope` — One user by `habbo_id`, for the profile and its subresources. No request.
- `resolve(string $name): ResolvedUser` — A current name (exact, case-insensitive) to its user and card. A name Furni.info does not hold is looked up live at Habbo: it costs more, spends one unit of the `upstream` budget, and the result's `answeredLive()` is true. Search (fuzzy, former names) is another endpoint. Throws: `NotFoundException`.
- `search(string $q): UserSearchQuery` — Fuzzy search on a current or former name, ranked by the server (1–25 hits, cost 2).

## Errors

Every exception extends `Furni\Exceptions\FurniException`. An error response becomes a
`FurniApiException` (message, `status()`, `slug()`, `problem()`, `response()`); the problem's
`slug` picks the class, and when the slug is not known the HTTP status does. Catch the specific
class, or `FurniApiException` for any API answer. All in namespace `Furni\Exceptions`.

| exception | extends | raised for | what it means |
|---|---|---|---|
| `AmbiguousIdentifierException` | `FurniApiException` | slug `ambiguous-identifier` | 409 ambiguous-identifier: `resolve($id)` without a `type`, and the id names both a floor and a wall item (they are numbered separately). Repeat the call with `type: FurniType::Floor` or `Wall`; `candidates()` lists both. |
| `BadRequestException` | `FurniApiException` | HTTP 400, slug `bad-request` | 400: the request was malformed or used a parameter incorrectly. |
| `CapturePendingException` | `FurniApiException` | slug `capture-pending` | 423 capture-pending: a stored room whose capture has not completed yet; retry shortly. |
| `ConfigurationException` | `InvalidArgumentException` | no API answer: raised by the SDK | The client was configured with an invalid option. Raised locally, before any I/O. |
| `DataUnavailableException` | `RuntimeException` | no API answer: raised by the SDK | The server served no data, and said why (or failed to answer, for a relation in partial mode). |
| `DeadlineExceededException` | `RuntimeException` | no API answer: raised by the SDK | The operation's wall budget (its profile's `wallBudget`) ran out before an attempt that was due could be sent. Nothing is dispatched once the budget is exhausted. |
| `FanOutLimitException` | `LogicException` | no API answer: raised by the SDK | A terminal would make more relation requests than its fan-out limit allows. It is a local safety decision against accidental N+1 work, not a quota guarantee, and it is never turned into unavailable data by `allowPartial()`. |
| `ForbiddenException` | `FurniApiException` | HTTP 403 | 403: the key may not access this resource. |
| `ForbiddenOriginException` | `ForbiddenException` | slug `forbidden-origin` | 403 forbidden-origin: a publishable (`pk_`) key was used from an `Origin` or `Referer` that is not on its allow-list. Publishable keys are for browsers, whose own Origin header the allow-list checks. A server-side app should use a secret (`sk_`) key; the SDK never sets an Origin. |
| `FurniApiException` | `RuntimeException` | no API answer: raised by the SDK | Furni.info answered with an error status. Specific subclasses exist for every documented problem type; this class itself is used for statuses the SDK has no more specific type for. |
| `HotelContextRequiredException` | `LogicException` | no API answer: raised by the SDK | The operation only has meaning for one hotel (e.g. resolving a hotel-numeric furni id), but the query was built from the canonical context. Raised locally, before any I/O. |
| `InvalidCursorException` | `BadRequestException` | slug `invalid-cursor` | 400 invalid-cursor: the cursor is malformed, or belongs to a different query (a cursor is bound to the filters and sort that produced it). Start again from the first page, without a cursor. |
| `InvalidCustomIdException` | `UnprocessableException` | slug `invalid-custom-id` | 422 invalid-custom-id: a composed room's custom_id must be 1–64 characters from A-Z, a-z, 0-9, underscore, dot, colon and hyphen |
| `InvalidMetaException` | `UnprocessableException` | slug `invalid-meta` | 422 invalid-meta: a composed room's meta is not a JSON object. |
| `InvalidParameterException` | `BadRequestException` | slug `invalid-parameter` | 400 invalid-parameter: a parameter has an invalid value; `param()` names it. |
| `InvalidSpecException` | `UnprocessableException` | slug `invalid-spec` | 422 invalid-spec: e.g. figure encoding found nothing encodable, or a room plan of more than 72 rows or a row of more than 72 tiles. |
| `MetaTooLargeException` | `UnprocessableException` | slug `meta-too-large` | 422 meta-too-large: a composed room's meta is over 2 KB. |
| `MethodNotAllowedException` | `FurniApiException` | HTTP 405, slug `method-not-allowed` | 405 method-not-allowed. |
| `MissingApiKeyException` | `LogicException` | no API answer: raised by the SDK | A keyed operation was called on a client that has no API key. Raised locally, before any I/O. |
| `NoArtAtSizeException` | `UnprocessableException` | slug `no-art-at-size` | 422 no-art-at-size: a furni render at a pixel `size` the item has no art for (its manifest may declare the size, but ships nothing for it). Never a scaled-down other size: ask for one of `availableSizes()`, or `size=icon`. |
| `NoHandItemArtException` | `NotFoundException` | slug `no-hand-item-art` | 404 no-hand-item-art: the hand item is listed but has no art for the requested `mode` and `direction` (art that is only a 1×1 placeholder frame counts as absent). Ask again with one of `availableDirections()` (in the mode you asked for) or one of `availableModes()`. |
| `NoSuchHandItemException` | `NotFoundException` | slug `no-such-hand-item` | 404 no-such-hand-item: a hand-item render for an id that is not in the hand-item reference (`$client->handItems()`, ids 0–9999): the game's table and the texts do not name it. The avatar render draws default art for such an id instead of failing. |
| `NotAcceptableException` | `FurniApiException` | HTTP 406, slug `not-acceptable` | 406 not-acceptable: the request's Accept header excluded application/json. |
| `NotFoundException` | `FurniApiException` | HTTP 404, slug `not-found` | 404 not-found: the entity does not exist. Nonexistence is never an availability state. Note: a deployment that does not serve an endpoint family also answers 404. |
| `PayloadTooLargeException` | `FurniApiException` | HTTP 413, slug `payload-too-large` | 413 payload-too-large. |
| `PrivateProfileException` | `ForbiddenException` | slug `private-profile` | 403 private-profile: the Habbo has a private profile; only the basic card is served. |
| `QuotaExceededException` | `FurniApiException` | slug `quota-exceeded` | 429 quota-exceeded: a *resource* quota (such as stored rooms) is full. Unlike `RateLimitExceededException` this is not time-based, so waiting does not help and the SDK never retries it. |
| `RateLimitExceededException` | `FurniApiException` | HTTP 429, slug `rate-limit-exceeded` | 429: a rate limit refused the request. |
| `RelationNotApplicableException` | `LogicException` | no API answer: raised by the SDK | The relation cannot exist for this entity according to the contract (for example clothing details on a furni that is not clothing). No request was made to find that out. |
| `RelationNotLoadedException` | `LogicException` | no API answer: raised by the SDK | A template read a relation the query never asked for. The fix is in the message: |
| `SceneTooLargeException` | `UnprocessableException` | slug `scene-too-large` | 422 scene-too-large: the room spec's canvas would exceed 4096×4096. |
| `SecretKeyRequiredException` | `ForbiddenException` | slug `secret-key-required` | 403 secret-key-required: a publishable key called a write that needs a secret key (composed rooms `POST`/`DELETE`;). Not an origin problem: use a secret key. |
| `ServerException` | `FurniApiException` | any other 5xx | 5xx: the server could not answer. Furni.info data endpoints answer 503 temporarily-unavailable rather than 500. |
| `SnapshotUnstableException` | `RuntimeException` | no API answer: raised by the SDK | `snapshot()` walked the collection `restarts + 1` times and `meta.freshness.as_of` moved during every walk, so no consistent set was assembled. Nothing partial is returned. Retry later, raise `maxRestarts`, or walk with `stream()` and accept a position-based walk. |
| `StreamConsumedException` | `LogicException` | no API answer: raised by the SDK | A `Stream` was iterated a second time. A stream is a single pass over live pages: once iteration has started (even if it was stopped early) it cannot be rewound, because replaying would silently repeat requests. Ask the query for a new stream to start again: `$query->stream()`; queries are immutable and reusable. |
| `SuspendedException` | `ForbiddenException` | slug `suspended` | 403 suspended: the key or app is suspended; the detail carries the reason and the appeal path. |
| `TemporarilyUnavailableException` | `ServerException` | HTTP 503, slug `temporarily-unavailable` | 503 temporarily-unavailable: the data cannot be served right now. `retryAfter()` says when the server suggests trying again. |
| `TooManyItemsException` | `UnprocessableException` | slug `too-many-items` | 422 too-many-items: a RoomSpec holds at most 2,000 floor items (a composed room or an ad-hoc room render). |
| `TooManyWallItemsException` | `UnprocessableException` | slug `too-many-wall-items` | 422 too-many-wall-items: a RoomSpec holds at most 500 wall items (a composed room or an ad-hoc room render). |
| `TransportException` | `RuntimeException` | no API answer: raised by the SDK | The request never produced an HTTP response: DNS, connect, TLS, timeout or connection reset. Safe to retry for idempotent operations (every operation is an idempotent GET). |
| `UnauthorizedException` | `FurniApiException` | HTTP 401, slug `unauthorized` | 401 unauthorized: the API key is missing, malformed, revoked or expired. |
| `UnexpectedResponseException` | `RuntimeException` | no API answer: raised by the SDK | The server answered, but not with something the Furni.info contract allows: an HTML page (for example an access proxy's login page), a redirect, malformed JSON, or JSON that is missing fields the contract makes required. The full response is available for diagnosis. |
| `UnknownLandscapeException` | `UnprocessableException` | slug `unknown-landscape` | 422 unknown-landscape: a well-formed `decor.landscape` id that names no landscape plane. |
| `UnknownParameterException` | `BadRequestException` | slug `unknown-parameter` | 400 unknown-parameter: the endpoint does not define this parameter (Furni.info never silently ignores one). `param()` names it. |
| `UnprocessableException` | `FurniApiException` | HTTP 422 | 422: a structurally valid request failed semantic validation. |

## Namespaces

The namespace to `use` for each public class, enum and interface. `Furni\Furni`, `Furni\Hotel` and `Furni\FurniSort` (with the other sort enums) are in the root namespace; `PriceState` is in `Furni\Enums`.

- `Furni`: `AchievementSort`, `BadgeOwnerSort`, `BadgeSort`, `Board`, `BundleData`, `BundleSort`, `Client`, `ClothingData`, `ClothingSort`, `ConcurrentResults`, `Config`, `CrackableData`, `CrackableSort`, `FriendSort`, `Furni`, `FurniData`, `FurniSort`, `Hotel`, `HotelBadgeSort`, `HotelContext`, `HotelData`, `ItemOfferSort`, `KeyExposure`, `LineSort`, `LtdSort`, `MemberSort`, `OfferSort`, `PopularityMetric`, `PriceSort`, `Profile`, `RawClient`, `RawResult`, `RecipeData`, `RecipeSort`, `RelationState`, `SerialSort`, `ShopHistorySort`, `ShopLimitedSort`, `ShopOfferSort`, `UserAchievementSort`, `UserBadgeSort`, `UserGroupSort`, `UserRoomSort`, `Version`, `WardrobeSort`, `WearerSort`
- `Furni\Cache`: `Cache`, `CacheInfo`, `CacheMode`, `CacheStatus`, `CacheStore`, `FileStore`, `MemoryStore`, `NullStore`, `Psr16Store`
- `Furni\Data\Achievements`: `AchievementCompletion`, `AchievementDetail`, `AchievementLevel`, `AchievementSummary`
- `Furni\Data\Badges`: `BadgeDetail`, `BadgeHotelFacet`, `BadgeImage`, `BadgeObservedCounts`, `BadgeOwner`, `BadgeSearchHit`, `BadgeSummary`
- `Furni\Data\Bundles`: `BundleDetail`, `BundleItem`, `BundleRelease`, `BundleSummary`, `BundleValuation`
- `Furni\Data\Clothing`: `ClothingCatalog`, `ClothingDetail`, `ClothingObservations`, `ClothingPalette`, `ClothingPart`, `ClothingPartType`, `ClothingPopularity`, `ClothingSummary`, `ColorStat`, `ColorStats`, `PaletteColor`, `PopularEntry`, `Popularity`, `PopularityTrend`, `PromoColor`, `Wearer`
- `Furni\Data\Crackables`: `CrackableDetail`, `CrackableSummary`, `CrackableValuation`
- `Furni\Data\Decor`: `DecorCategory`, `DecorColor`, `DecorLandscape`, `DecorVariant`, `LandscapeScene`, `LandscapeSky`
- `Furni\Data\Effects`: `Effect`
- `Furni\Data\Events`: `Event`, `EventProvenance`, `EventState`
- `Furni\Data\Figures`: `FigureColor`, `FigurePalette`, `FigureSet`, `FigureSetPart`, `OutfitPart`, `PartCapabilities`
- `Furni\Data\Furni`: `Behaviours`, `BundleMembership`, `BundleMemberships`, `BundlePrice`, `Capabilities`, `CatalogInfo`, `Category`, `DeclaredBehaviours`, `Dimensions`, `DropSource`, `FurniDetail`, `FurniFacts`, `FurniListObservations`, `FurniNameRow`, `FurniNames`, `FurniObservations`, `FurniSearchHit`, `FurniSummary`, `Ingredient`, `Line`, `ListPrice`, `LootContext`, `LootItem`, `LootPack`, `LootTable`, `Recipe`, `RecipeContext`, `RecipeValuation`, `ResolveCandidate`, `Revision`, `RevisionAssets`, `RevisionDetail`, `RevisionDiff`, `RevisionHistory`, `RevisionState`, `RevisionTransition`, `SimilarItem`, `SummaryCapabilities`, `VisualMeta`, `VisualResult`, `VisualState`, `VisualTransition`
- `Furni\Data\Groups`: `GroupCounts`, `GroupDetail`, `GroupMember`, `GroupObservations`, `GroupSearchHit`, `GroupSummary`, `ResolvedGroup`
- `Furni\Data\HandItems`: `HandItem`
- `Furni\Data\Hotels`: `HotelActivity`, `HotelLane`, `HotelMarket`, `HotelPopulation`, `HotelSummary`, `PresenceOnline`, `PresencePoint`, `PresenceRooms`, `PresenceSnapshot`
- `Furni\Data\Insights`: `Deal`, `LeaderboardEntry`, `MarketStats`, `Mover`, `TrendingItem`, `VolumeLeader`
- `Furni\Data\Market`: `GroupEntry`, `HistoryPoint`, `ListingEntry`, `LtdLine`, `MarketEntry`, `MarketEvent`, `MarketState`, `PriceHead`, `PriceRow`, `Representative`, `SerialSighting`, `UnrecognizedEntry`
- `Furni\Data\Meta`: `BurstBucket`, `ChangelogEntry`, `CoverageRow`, `QuotaApp`, `QuotaDaily`, `QuotaDailyScope`, `QuotaKey`, `QuotaLimits`, `QuotaUsage`
- `Furni\Data\Recipes`: `CraftingTable`, `RecipeDetail`, `RecipeSummary`, `RecipeTable`
- `Furni\Data\Rooms`: `GroupRef`, `RatingPoint`, `ResolvedRoom`, `RoomDetail`, `RoomObservations`, `RoomSearchHit`, `RoomSummary`
- `Furni\Data\Search`: `SearchSection`
- `Furni\Data\Shop`: `LimitedStock`, `ShopLimited`, `ShopOffer`, `ShopPage`, `ShopPageDetail`, `ShopPageRef`, `ShopPages`, `ShopPresenceInterval`, `ShopPrice`, `ShopProduct`
- `Furni\Data\Users`: `BadgeAchievement`, `FriendEntry`, `GroupMembership`, `Outfit`, `OutfitValuation`, `ResolvedUser`, `Session`, `UserAchievement`, `UserBadge`, `UserCard`, `UserCollected`, `UserCounts`, `UserObservations`, `UserPresence`, `UserProfile`, `UserProgression`, `UserRef`, `UserSearchHit`, `WardrobeItem`
- `Furni\Diagnostics`: `RepeatedRequests`
- `Furni\Enums`: `Acquisition`, `ActivityClass`, `AsOfKind`, `AvailabilityReason`, `AvailabilityState`, `BadgeImageFormat`, `BadgeImageState`, `BadgeMatchedOn`, `CadenceClass`, `ChangelogKind`, `CoverageState`, `DatasetHealth`, `DealConfidence`, `DealSort`, `EarliestKnownPrecision`, `EffectKind`, `Emptiness`, `EntryKind`, `EventSort`, `EventType`, `FurniType`, `Gender`, `GroupType`, `HandMode`, `HealthStatus`, `HistoryPeriod`, `HistoryResolution`, `HistorySource`, `LootSource`, `MarketEventType`, `MatchedOn`, `MoveDirection`, `MoverWindow`, `OutfitTotalReason`, `PointType`, `PopularityLabel`, `PresenceBucket`, `PresenceTracking`, `PriceState`, `ProductKind`, `PromoColorMethod`, `ProvenanceKind`, `RarityTier`, `RefKind`, `RevisionSource`, `SearchKind`, `ShopCurrency`, `TimingBasis`, `TransitionKind`, `UserGroup`, `VisualBehaviour`, `VolumeBy`
- `Furni\Erasures`: `ErasedSubjects`, `ErasureCursor`, `ErasureNotice`, `ErasureRetentionExceeded`, `ErasureSyncInterrupted`, `ErasureSyncResult`, `ErasuresQuery`, `InMemoryErasedSubjects`
- `Furni\Events`: `AttemptFinished`, `Event`, `Events`, `RepeatedRequestDetected`, `RequestFailed`, `RequestFinished`, `RetryScheduled`
- `Furni\Exceptions`: `AmbiguousIdentifierException`, `BadRequestException`, `CapturePendingException`, `ConfigurationException`, `DataUnavailableException`, `DeadlineExceededException`, `FanOutLimitException`, `ForbiddenException`, `ForbiddenOriginException`, `FurniApiException`, `FurniException`, `HotelContextRequiredException`, `InvalidCursorException`, `InvalidCustomIdException`, `InvalidMetaException`, `InvalidParameterException`, `InvalidSpecException`, `MetaTooLargeException`, `MethodNotAllowedException`, `MissingApiKeyException`, `NoArtAtSizeException`, `NoHandItemArtException`, `NoSuchHandItemException`, `NotAcceptableException`, `NotFoundException`, `PayloadTooLargeException`, `PrivateProfileException`, `Problem`, `QuotaExceededException`, `RateLimitExceededException`, `RelationNotApplicableException`, `RelationNotLoadedException`, `RetryableException`, `SceneTooLargeException`, `SecretKeyRequiredException`, `ServerException`, `SnapshotUnstableException`, `StreamConsumedException`, `SuspendedException`, `TemporarilyUnavailableException`, `TooManyItemsException`, `TooManyWallItemsException`, `TransportException`, `UnauthorizedException`, `UnexpectedResponseException`, `UnknownLandscapeException`, `UnknownParameterException`, `UnprocessableException`
- `Furni\Execution`: `Attempt`, `CostBasis`, `CostEstimate`, `ExecutionReport`, `ExecutionStep`, `FanOutPhase`, `Plan`, `PlannedRelation`, `PlannedRequest`
- `Furni\Feeds`: `EventCorrected`, `EventRetracted`, `Feed`, `FeedAttribution`, `FeedCaughtUp`, `FeedCheckpoint`, `FeedCheckpointed`, `FeedPoll`, `FeedRecovered`, `FeedStart`, `FeedUnavailable`, `Follow`
- `Furni\Http`: `AsyncTransport`, `Deprecation`, `GuzzleTransport`, `Headers`, `Request`, `Response`, `ResponseInfo`, `TransferTimings`, `Transport`
- `Furni\Meta`: `Availability`, `Coverage`, `Freshness`, `GroupAvailability`, `GroupFreshness`, `Meta`, `Method`, `PageInfo`, `Population`, `Provenance`, `Ref`, `Timing`
- `Furni\Query`: `PaginatedQuery`, `Query`, `Stream`
- `Furni\Query\Achievements`: `AchievementsQuery`, `BoundedAchievementsQuery`
- `Furni\Query\Badges`: `BadgeOwnersQuery`, `BadgeScope`, `BadgesQuery`, `BoundedBadgesQuery`, `HotelBadgesQuery`
- `Furni\Query\Bundles`: `BoundedBundlesQuery`, `BundlesQuery`
- `Furni\Query\Clothing`: `BoundedClothingQuery`, `BoundedPopularClothingQuery`, `ClothingPartsQuery`, `ClothingQuery`, `ClothingStatsScope`, `ColorsQuery`, `HotelClothingQuery`, `PopularClothingQuery`, `PopularityQuery`, `WearersQuery`
- `Furni\Query\Crackables`: `BoundedCrackablesQuery`, `CrackablesQuery`
- `Furni\Query\Decor`: `RoomDecorQuery`
- `Furni\Query\Effects`: `EffectsQuery`
- `Furni\Query\Events`: `ActivityQuery`, `BoundedEventsQuery`, `BoundedSessionsQuery`, `EventHistoryQuery`, `EventStreamQuery`, `EventWatch`, `SessionsQuery`
- `Furni\Query\Figures`: `BoundedFigureSetsQuery`, `FigurePalettesQuery`, `FigureSetsQuery`
- `Furni\Query\Furni`: `BoundedFurniQuery`, `BoundedLineQuery`, `BoundedLinesQuery`, `BoundedUpcomingQuery`, `BundleMembershipsQuery`, `CatalogueWatch`, `CategoriesQuery`, `FurniItemScope`, `FurniQuery`, `FurniSearch`, `LineQuery`, `LinesQuery`, `LootContextQuery`, `NamesQuery`, `RecipeContextQuery`, `RevisionQuery`, `RevisionsQuery`, `SimilarQuery`, `UpcomingQuery`, `VisualQuery`
- `Furni\Query\Groups`: `BoundedMembersQuery`, `GroupScope`, `MembersQuery`
- `Furni\Query\HandItems`: `HandItemsQuery`
- `Furni\Query\Hotels`: `HotelsQuery`
- `Furni\Query\Insights`: `BoundedDealsQuery`, `BoundedLeaderboardQuery`, `BoundedMoversQuery`, `BoundedTrendingQuery`, `BoundedVolumeQuery`, `DealsQuery`, `LeaderboardQuery`, `MoversQuery`, `StatsQuery`, `TrendingQuery`, `VolumeQuery`
- `Furni\Query\Market`: `BoundedLtdLinesQuery`, `BoundedMarketEventsQuery`, `BoundedMarketHistoryQuery`, `BoundedOffersQuery`, `BoundedPricesQuery`, `FurniMarketScope`, `ItemMarketEventsQuery`, `ItemOffersQuery`, `LtdLinesQuery`, `MarketEventsQuery`, `MarketHistoryQuery`, `OffersQuery`, `PriceWatch`, `PricesQuery`, `SerialsQuery`
- `Furni\Query\Meta`: `BoundedChangelogQuery`, `ChangelogQuery`, `CoverageQuery`, `HealthQuery`, `QuotaQuery`
- `Furni\Query\Presence`: `BoundedPresenceHistoryQuery`, `PresenceHistoryQuery`, `PresenceScope`
- `Furni\Query\Recipes`: `BoundedCraftingTableQuery`, `BoundedRecipeTablesQuery`, `BoundedRecipesQuery`, `CraftingTableQuery`, `RecipeTablesQuery`, `RecipesQuery`
- `Furni\Query\Rooms`: `BoundedRatingsQuery`, `RatingsQuery`, `RoomScope`
- `Furni\Query\Search`: `BadgeSearchQuery`, `GroupSearchQuery`, `HotelSearchQuery`, `RoomSearchQuery`, `UserSearchQuery`
- `Furni\Query\Shop`: `BoundedShopHistoryQuery`, `BoundedShopLimitedQuery`, `BoundedShopOffersQuery`, `ShopHistoryQuery`, `ShopLimitedQuery`, `ShopOffersQuery`, `ShopPageQuery`, `ShopPagesQuery`
- `Furni\Query\Users`: `BoundedFriendsQuery`, `BoundedUserAchievementsQuery`, `BoundedUserBadgesQuery`, `BoundedUserGroupsQuery`, `BoundedUserRoomsQuery`, `BoundedWardrobeQuery`, `FriendsQuery`, `OutfitQuery`, `PresenceQuery`, `UserAchievementsQuery`, `UserBadgesQuery`, `UserGroupsQuery`, `UserRoomsQuery`, `UserScope`, `WardrobeQuery`
- `Furni\RateLimit`: `LegacyDailyLimit`, `RateLimitLayer`, `RateLimitSnapshot`, `RateLimitState`
- `Furni\Render`: `Action`, `AvatarRender`, `BadgeArt`, `BadgeArtFormat`, `ClothingRender`, `FurniRender`, `Gender`, `Gesture`, `GifAlpha`, `HandItemRender`, `ImageUrl`, `Mannequin`, `OutfitRender`, `PartRender`, `PostedRoomRender`, `Render`, `RenderFormat`, `RenderImage`, `RenderUrl`, `RoomRender`, `RoomTexture`, `ShowcaseRender`, `StateToken`, `StoredRoomRender`, `UserRender`, `WearColor`, `WearPiece`
- `Furni\Render\Composed`: `ComposedRoom`, `ComposedRoomSaved`, `ComposedRooms`
- `Furni\Render\Room`: `AreaHide`, `FloorItem`, `RoomSpec`, `RoomStack`, `StackItem`, `WallItem`
- `Furni\Resources`: `FiguresResource`, `GroupsResource`, `LeaderboardsResource`, `MarketResource`, `MetaResource`, `RoomsResource`, `ShopResource`, `UsersResource`
- `Furni\Results`: `Aggregate`, `Page`, `Relation`, `RelationFailure`, `Result`, `ResultList`, `ResultMap`
- `Furni\Results\Bundles`: `Bundle`, `BundleEntry`, `BundleResult`
- `Furni\Results\Clothing`: `ClothingEntry`, `ClothingItem`, `ClothingResult`
- `Furni\Results\Crackables`: `Crackable`, `CrackableEntry`, `CrackableResult`
- `Furni\Results\Decor`: `RoomDecor`
- `Furni\Results\Events`: `EventDelta`
- `Furni\Results\Figures`: `DecodedFigure`, `EncodedFigure`
- `Furni\Results\Furni`: `FurniDelta`, `FurniEntry`, `FurniItem`, `FurniMatch`, `FurniResult`, `ResolvedFurni`
- `Furni\Results\Hotels`: `HotelEntry`, `HotelList`, `HotelPresence`
- `Furni\Results\Market`: `BookSnapshot`, `FurniMarket`, `ItemBook`, `MarketHistory`, `PriceDelta`, `SerialHistory`, `Watermark`
- `Furni\Results\Meta`: `CoverageLedger`, `Health`, `Quota`
- `Furni\Results\Recipes`: `Recipe`, `RecipeEntry`, `RecipeResult`
- `Furni\Results\Search`: `HotelSearch`
- `Furni\Results\Users`: `UserAchievements`
- `Furni\Support`: `Clock`, `Sleeper`, `SystemClock`, `SystemSleeper`
- `Furni\Testing`: `BadgeFixtures`, `EventFixtures`, `FakeClock`, `FakeSleeper`, `FeedServer`, `HotelFixtures`, `InsightFixtures`, `MarketFixtures`, `MockResponse`, `MockTransport`, `RenderFixtures`, `SearchFixtures`, `ShopFixtures`, `StatsFixtures`, `UserFixtures`

## Enums

Every public enum with its cases. `Case = 'value'` is the backing value (what the API sends, and what
`from()` and `tryFrom()` take); an enum with no value is listed by case name only. Response-side enums also have an `Unrecognized` case (the SDK's
stand-in for a value it does not know yet; it is never sent and is left out of the lists below): loop over
`Hotel::known()` or `SomeEnum::known()`, never `cases()`, to build a picker or a table. Namespaces are above.

- `AchievementSort`: `Name = 'name'`, `Category = 'category'`, `CreatedAt = 'created_at'`, `CreatedAtDesc = '-created_at'`
- `Acquisition`: `Shop = 'shop'`, `Campaign = 'campaign'`, `Rare = 'rare'`, `Crafted = 'crafted'`, `Crackable = 'crackable'`, `BundleExclusive = 'bundle_exclusive'`, `Unknown = 'unknown'`
- `ActivityClass`: `Active = 'active'`, `Recent = 'recent'`, `Idle = 'idle'`, `Dormant = 'dormant'`
- `AsOfKind`: `Observed = 'observed'`, `Verified = 'verified'`, `Computed = 'computed'`, `Closed = 'closed'`
- `AvailabilityReason`: `AssetsNotExtracted = 'assets-not-extracted'`, `BaselineOnly = 'baseline-only'`, `NoCraftingRelations = 'no-crafting-relations'`, `NoLootRelations = 'no-loot-relations'`, `NoMatch = 'no-match'`, `NotInAnyBundle = 'not-in-any-bundle'`, `PresenceNotStarted = 'presence-not-started'`, `RecipesNotRead = 'recipes-not-read'`, `SummaryNotStarted = 'summary-not-started'`, `ActiveCountsNotStarted = 'active-counts-not-started'`, `ConfirmationOverdue = 'confirmation-overdue'`, `NoPricedItemsMatch = 'no-priced-items-match'`, `ItemNeverPriced = 'item-never-priced'`, `NotMarketplaceTraded = 'not-marketplace-traded'`, `PriceHeadStale = 'price-head-stale'`, `NoOpenOffers = 'no-open-offers'`, `NoOpenOffersMatch = 'no-open-offers-match'`, `SweepOverdue = 'sweep-overdue'`, `HotelOfferBookNotCollected = 'hotel-offer-book-not-collected'`, `UnresolvedListingsOmitted = 'unresolved-listings-omitted'`, `GroupedEntriesNotCollected = 'grouped-entries-not-collected'`, `NotLimitedEdition = 'not-limited-edition'`, `NoSerialsSeen = 'no-serials-seen'`, `UserNotVisited = 'user-not-visited'`, `ProgressionNotCollected = 'progression-not-collected'`, `PrivateProfile = 'private-profile'`, `HiddenOrEmpty = 'hidden-or-empty'`, `OwnListNotCollected = 'own-list-not-collected'`, `FriendsNotCollected = 'friends-not-collected'`, `ListNotRepulled = 'list-not-repulled'`, `PresenceStale = 'presence-stale'`, `NeverObservedWearing = 'never-observed-wearing'`, `BadgesNotCollected = 'badges-not-collected'`, `NoBadges = 'no-badges'`, `AchievementsNotCollected = 'achievements-not-collected'`, `NoProgress = 'no-progress'`, `GroupsNotCollected = 'groups-not-collected'`, `NoGroups = 'no-groups'`, `RoomsNotCollected = 'rooms-not-collected'`, `NoRooms = 'no-rooms'`, `NoCompleteWalk = 'no-complete-walk'`, `NoMembers = 'no-members'`, `NoSnapshotsInRange = 'no-snapshots-in-range'`, `CatalogueNotRefreshed = 'catalogue-not-refreshed'`, `NoProgressCollected = 'no-progress-collected'`, `AcquisitionIncomplete = 'acquisition-incomplete'`, `NoChangesObserved = 'no-changes-observed'`, `NoBaselinePull = 'no-baseline-pull'`, `PresenceNotTracked = 'presence-not-tracked'`, `PublicStatusUnconfirmed = 'public-status-unconfirmed'`, `NoSessionsInRange = 'no-sessions-in-range'`, `NoEventsInWindow = 'no-events-in-window'`, `ActivityFeedLagging = 'activity-feed-lagging'`, `PresenceHistoryNotRetained = 'presence-history-not-retained'`, `RangeBeforeSeries = 'range-before-series'`, `BadgeNotOnHotel = 'badge-not-on-hotel'`, `BadgeArtNotMirrored = 'badge-art-not-mirrored'`, `NoObservedOwners = 'no-observed-owners'`, `NeverObservedWorn = 'never-observed-worn'`, `NotColorable = 'not-colorable'`, `BoardEmpty = 'board-empty'`, `InsightNotRefreshed = 'insight-not-refreshed'`, `SectionUnavailable = 'section-unavailable'`, `SectionTimeout = 'section-timeout'`, `SectionFailed = 'section-failed'`, `NoSimilarItems = 'no-similar-items'`, `EventFeedLagging = 'event-feed-lagging'`, `EventFeedNotCollected = 'event-feed-not-collected'`, `NoMoversMatch = 'no-movers-match'`, `WindowNotCollected = 'window-not-collected'`, `BucketsNotClosed = 'buckets-not-closed'`, `DailyNotCollected = 'daily-not-collected'`, `HourlyNotCollected = 'hourly-not-collected'`, `HourlyNotObserved = 'hourly-not-observed'`, `NoActivityInWindow = 'no-activity-in-window'`, `HotelShopNotCollected = 'hotel-shop-not-collected'`, `ShopObservationOverdue = 'shop-observation-overdue'`, `CatalogIndexNotArchived = 'catalog-index-not-archived'`, `PageHasNoOffers = 'page-has-no-offers'`, `NoOffersMatch = 'no-offers-match'`, `NoLimitedOffers = 'no-limited-offers'`, `NeverInShopSinceTracking = 'never-in-shop-since-tracking'`, `NoDealsMatch = 'no-deals-match'`, `NoTrendingItems = 'no-trending-items'`, `NoVolumeInWindow = 'no-volume-in-window'`, `StatsNotRefreshed = 'stats-not-refreshed'`, `HistoryAcquisitionUnverified = 'history-acquisition-unverified'`
- `AvailabilityState`: `Available = 'available'`, `KnownEmpty = 'known_empty'`, `Indeterminate = 'indeterminate'`, `NotCollected = 'not_collected'`, `NotCovered = 'not_covered'`, `Stale = 'stale'`, `Unavailable = 'unavailable'`
- `BadgeArtFormat`: `Gif = 'gif'`, `Png = 'png'`
- `BadgeImageFormat`: `Gif = 'gif'`, `Png = 'png'`
- `BadgeImageState`: `Available = 'available'`, `Missing = 'missing'`
- `BadgeMatchedOn`: `Code = 'code'`, `Name = 'name'`
- `BadgeOwnerSort`: `FirstSeen = 'first_seen'`, `FirstSeenDesc = '-first_seen'`, `Random = 'random'`
- `BadgeSort`: `Code = 'code'`, `Name = 'name'`
- `Board`: `BadgeCollectors = 'badge-collectors'`, `RarestBadges = 'rarest-badges'`, `TopRatedRooms = 'top-rated-rooms'`, `LargestGroups = 'largest-groups'`, `MostWornClothing = 'most-worn-clothing'`, `Levels = 'levels'`
- `BundleData`: `Details = 'details'`
- `BundleSort`: `FirstReleaseDesc = '-first_release'`, `FirstRelease = 'first_release'`, `Name = 'name'`, `NameDesc = '-name'`, `Code = 'code'`, `CodeDesc = '-code'`, `Price = 'price'`, `PriceDesc = '-price'`
- `CacheMode`: `Default = 'default'`, `Revalidate = 'revalidate'`, `Bypass = 'bypass'`
- `CacheStatus`: `Hit = 'hit'`, `Revalidated = 'revalidated'`, `Refreshed = 'refreshed'`, `Miss = 'miss'`, `Bypass = 'bypass'`, `NotCacheable = 'not-cacheable'`
- `CadenceClass`: `Realtime = 'realtime'`, `NearRealtime = 'near_realtime'`, `Warm = 'warm'`, `Batch = 'batch'`, `Static = 'static'`
- `ChangelogKind`: `Added = 'added'`, `Changed = 'changed'`, `Deprecated = 'deprecated'`, `Removed = 'removed'`
- `ClothingData`: `Details = 'details'`
- `ClothingSort`: `Classname = 'classname'`, `ClassnameDesc = '-classname'`, `Name = 'name'`, `NameDesc = '-name'`, `Release = 'release'`, `ReleaseDesc = '-release'`
- `CostBasis`: `Learned = 'learned'`, `Default = 'default'`, `Mixed = 'mixed'`
- `CoverageState`: `Collected = 'collected'`, `NotCollected = 'not_collected'`, `Paused = 'paused'`
- `CrackableData`: `Details = 'details'`
- `CrackableSort`: `Classname = 'classname'`, `ClassnameDesc = '-classname'`, `UniqueDrops = 'unique_drops'`, `UniqueDropsDesc = '-unique_drops'`
- `DatasetHealth`: `Ok = 'ok'`, `Stale = 'stale'`, `Unavailable = 'unavailable'`
- `DealConfidence`: `Low = 'low'`, `Medium = 'medium'`, `High = 'high'`
- `DealSort`: `DiscountDesc = '-discount'`, `CurrentPrice = 'current_price'`, `SoldCount30dDesc = '-sold_count_30d'`
- `EarliestKnownPrecision`: `Observed = 'observed'`, `ArchiveCapture = 'archive_capture'`
- `EffectKind`: `Effect = 'fx'`, `Dance = 'dance'`
- `Emptiness`: `KnownEmpty = 'known_empty'`, `Indeterminate = 'indeterminate'`
- `EntryKind`: `Group = 'group'`, `Listing = 'listing'`
- `EventSort`: `NewestFirst = '-detected_at'`, `OldestFirst = 'detected_at'`
- `EventType`: `UserRenamed = 'user.renamed'`, `UserMottoChanged = 'user.motto_changed'`, `UserLevelUp = 'user.level_up'`, `UserOutfitChanged = 'user.outfit_changed'`, `UserBadgeFirstSeen = 'user.badge_first_seen'`, `UserFriendAdded = 'user.friend_added'`, `UserFriendRemoved = 'user.friend_removed'`, `UserGroupJoined = 'user.group_joined'`, `UserGroupLeft = 'user.group_left'`, `UserGroupAdminGained = 'user.group_admin_gained'`, `UserGroupAdminLost = 'user.group_admin_lost'`, `UserRoomAcquired = 'user.room_acquired'`, `UserRoomLost = 'user.room_lost'`, `UserCameOnline = 'user.came_online'`, `UserWentOffline = 'user.went_offline'`, `GroupMemberJoined = 'group.member_joined'`, `GroupMemberLeft = 'group.member_left'`, `GroupAdminGained = 'group.admin_gained'`, `GroupAdminLost = 'group.admin_lost'`, `RoomRenamed = 'room.renamed'`, `RoomOwnerAcquired = 'room.owner_acquired'`, `RoomOwnerLost = 'room.owner_lost'`
- `FanOutPhase`: `Initial = 'initial'`, `Continuation = 'continuation'`
- `Feed`: `MarketEvents = 'market_events'`, `Activity = 'activity'`
- `FriendSort`: `Name = 'name'`, `SinceDesc = '-since'`, `Since = 'since'`
- `FurniData`: `Details = 'details'`, `Names = 'names'`, `Revisions = 'revisions'`, `Recipes = 'recipes'`, `Bundles = 'bundles'`, `Loot = 'loot'`, `Clothing = 'clothing'`, `Market = 'market'`
- `FurniSort`: `Classname = 'classname'`, `ClassnameDesc = '-classname'`, `Name = 'name'`, `NameDesc = '-name'`, `Release = 'release'`, `ReleaseDesc = '-release'`, `Revision = 'revision'`, `RevisionDesc = '-revision'`, `FirstSeen = 'first_seen'`, `FirstSeenDesc = '-first_seen'`
- `FurniType`: `Floor = 'floor'`, `Wall = 'wall'`, `Clothing = 'clothing'`, `Effect = 'effect'`, `Badge = 'badge'`, `Pet = 'pet'`, `Other = 'other'`
- `Gender` (`Furni\Enums`): `Male = 'M'`, `Female = 'F'`, `Unisex = 'U'`
- `Gender` (`Furni\Render`): `Male = 'M'`, `Female = 'F'`
- `Gesture`: `Smile = 'sml'`, `Sad = 'sad'`, `Angry = 'agr'`, `Surprised = 'srp'`, `Speak = 'spk'`, `Eyeblink = 'eyb'`
- `GifAlpha`: `Dither = 'dither'`, `Threshold = 'threshold'`
- `GroupType`: `Normal = 'normal'`, `Exclusive = 'exclusive'`, `Closed = 'closed'`
- `HandMode`: `Carry = 'crr'`, `Drink = 'drk'`
- `HealthStatus`: `Ok = 'ok'`, `Degraded = 'degraded'`
- `HistoryPeriod`: `Days7 = '7d'`, `Days14 = '14d'`, `Days30 = '30d'`, `Days90 = '90d'`, `Year = '1y'`, `All = 'all'`
- `HistoryResolution`: `Daily = 'daily'`, `Hourly = 'hourly'`
- `HistorySource`: `FurniInfo = 'furni.info'`, `HabboapiSite = 'habboapi.site'`
- `Hotel`: `NL = 'nl'`, `COM = 'com'`, `DE = 'de'`, `ES = 'es'`, `FR = 'fr'`, `FI = 'fi'`, `IT = 'it'`, `BR = 'br'`, `TR = 'tr'`
- `HotelBadgeSort`: `Code = 'code'`, `Name = 'name'`, `OfficialOwners = 'official_owners'`, `OfficialOwnersDesc = '-official_owners'`, `Earners30d = 'earners_30d'`, `Earners30dDesc = '-earners_30d'`, `FirstSeen = 'first_seen'`, `FirstSeenDesc = '-first_seen'`
- `HotelData`: `Presence = 'presence'`, `Population = 'population'`, `Activity = 'activity'`, `Market = 'market'`
- `ItemOfferSort`: `Price = 'price'`, `PriceDesc = '-price'`, `FirstSeen = 'first_seen_at'`, `FirstSeenDesc = '-first_seen_at'`, `Serial = 'serial'`
- `KeyExposure`: `Secret = 'secret'`, `Publishable = 'publishable'`
- `LineSort`: `Release = 'release'`, `ReleaseDesc = '-release'`, `Classname = 'classname'`, `ClassnameDesc = '-classname'`, `Name = 'name'`, `NameDesc = '-name'`
- `LootSource`: `Furni = 'furni'`, `ArchiveHabbodex = 'archive:habbodex'`
- `LtdSort`: `LastSeenDesc = '-last_seen_at'`, `Classname = 'classname'`, `DistinctSerialsDesc = '-distinct_serials_seen'`, `OpenSerialsDesc = '-open_serials'`, `CheapestOpen = 'cheapest_open'`
- `Mannequin`: `Default = 'default'`, `Ghost = 'ghost'`, `Outline = 'outline'`, `DefaultInverted = 'default_inverted'`, `GhostInverted = 'ghost_inverted'`, `OutlineInverted = 'outline_inverted'`
- `MarketEventType`: `Listed = 'market.listed'`, `Delisted = 'market.delisted'`, `PriceDropped = 'market.price_dropped'`, `PriceRose = 'market.price_rose'`, `Appeared = 'market.appeared'`, `Disappeared = 'market.disappeared'`, `OfferListed = 'market.offer_listed'`, `OfferVanished = 'market.offer_vanished'`
- `MatchedOn`: `Name = 'name'`, `FormerName = 'former_name'`
- `MemberSort`: `SinceDesc = '-since'`, `Since = 'since'`, `Name = 'name'`, `AccountCreatedDesc = '-member_account_created_at'`
- `MoveDirection`: `Up = 'up'`, `Down = 'down'`
- `MoverWindow`: `Hours24 = '24h'`, `Days7 = '7d'`, `Days30 = '30d'`
- `OfferSort`: `Price = 'price'`, `PriceDesc = '-price'`, `FirstSeen = 'first_seen_at'`, `FirstSeenDesc = '-first_seen_at'`
- `OutfitTotalReason`: `NoTradeableParts = 'no-tradeable-parts'`, `NoCurrentPrices = 'no-current-prices'`
- `PointType`: `Diamonds = 'diamonds'`, `Duckets = 'duckets'`, `Other = 'other'`
- `PopularityLabel`: `VeryNiche = 'very_niche'`, `Niche = 'niche'`, `Common = 'common'`, `Popular = 'popular'`, `WildlyPopular = 'wildly_popular'`
- `PopularityMetric`: `Wearers = 'wearers'`, `Owners = 'owners'`
- `PresenceBucket`: `Minute = 60`, `FiveMinutes = 300`, `Hour = 3600`, `Day = 86400`
- `PresenceTracking`: `Minute = 'minute'`, `Sweep = 'sweep'`
- `PriceSort`: `Classname = 'classname'`, `CurrentPrice = 'current_price'`, `CurrentPriceDesc = '-current_price'`, `AsOf = 'as_of'`, `AsOfDesc = '-as_of'`, `VerifiedAt = 'verified_at'`, `VerifiedAtDesc = '-verified_at'`
- `PriceState`: `Priced = 'priced'`, `NoOffers = 'no_offers'`, `Unknown = 'unknown'`, `Expired = 'expired'`
- `ProductKind`: `Furni = 'furni'`, `Badge = 'badge'`, `Effect = 'effect'`, `Bot = 'bot'`, `Pet = 'pet'`, `Other = 'other'`
- `PromoColorMethod`: `Mask = 'mask'`, `PaletteSnap = 'palette_snap'`, `Manual = 'manual'`
- `ProvenanceKind`: `Fact = 'fact'`, `Observed = 'observed'`, `Derived = 'derived'`, `Archived = 'archived'`
- `RarityTier`: `Unique = 'unique'`, `Legendary = 'legendary'`, `Mythical = 'mythical'`, `Epic = 'epic'`, `Rare = 'rare'`, `Uncommon = 'uncommon'`, `Common = 'common'`
- `RecipeData`: `Details = 'details'`
- `RecipeSort`: `Output = 'output'`, `Table = 'table'`
- `RefKind`: `Hotel = 'hotel'`, `User = 'user'`, `Group = 'group'`, `Room = 'room'`, `Furni = 'furni'`, `Clothing = 'clothing'`, `Badge = 'badge'`, `Achievement = 'achievement'`, `Bundle = 'bundle'`, `Revision = 'revision'`, `StoredRoom = 'stored_room'`
- `RelationState`: `NotRequested = 'not_requested'`, `NotApplicable = 'not_applicable'`, `Loaded = 'loaded'`, `Unavailable = 'unavailable'`
- `RenderFormat`: `Webp = 'webp'`, `Png = 'png'`, `Apng = 'apng'`, `Gif = 'gif'`
- `RevisionSource`: `Furni = 'furni'`, `Wayback = 'wayback'`
- `SearchKind`: `Users = 'users'`, `Groups = 'groups'`, `Rooms = 'rooms'`, `Furni = 'furni'`, `Badges = 'badges'`
- `SerialSort`: `Serial = 'serial'`, `FirstSeenDesc = '-first_seen_at'`, `LastSeenDesc = '-last_seen_at'`, `Price = 'price'`
- `ShopCurrency`: `Credits = 'credits'`, `Diamonds = 'diamonds'`, `Duckets = 'duckets'`, `Other = 'other'`
- `ShopHistorySort`: `FirstSeenDesc = '-first_seen_at'`, `FirstSeen = 'first_seen_at'`
- `ShopLimitedSort`: `SoldShareDesc = '-sold_share'`, `Remaining = 'remaining'`, `FirstSeenDesc = '-first_seen_at'`, `Credits = 'credits'`
- `ShopOfferSort`: `Page = 'page'`, `Credits = 'credits'`, `CreditsDesc = '-credits'`, `Name = 'name'`
- `StateToken`: `Idle = 'idle'`, `Off = 'off'`, `Default = 'default'`, `Active = 'active'`, `On = 'on'`, `Toggled = 'toggled'`
- `TimingBasis`: `Published = 'published'`, `Confirmed = 'confirmed'`, `FirstSighting = 'first_sighting'`, `MissedTwice = 'missed_twice'`, `ScrapeDiff = 'scrape_diff'`, `SweepDiff = 'sweep_diff'`, `Poll = 'poll'`, `Snapshot = 'snapshot'`, `Capture = 'capture'`
- `TransitionKind`: `Redrawn = 'redrawn'`, `Recropped = 'recropped'`, `SpritesChanged = 'sprites_changed'`, `MetadataOnly = 'metadata_only'`
- `UserAchievementSort`: `ScoreDesc = '-score'`, `Score = 'score'`, `Level = 'level'`, `LevelDesc = '-level'`, `Name = 'name'`
- `UserBadgeSort`: `FirstSeenDesc = '-first_seen_at'`, `FirstSeen = 'first_seen_at'`, `Rarity = 'rarity'`, `Code = 'code'`
- `UserGroup`: `Progression = 'progression'`, `SelectedBadges = 'selected_badges'`, `Counts = 'counts'`, `Collected = 'collected'`
- `UserGroupSort`: `SinceDesc = '-since'`, `Since = 'since'`, `Name = 'name'`, `MemberCountDesc = '-member_count'`
- `UserRoomSort`: `RatingDesc = '-rating'`, `Rating = 'rating'`, `CreatedAt = 'created_at'`, `CreatedAtDesc = '-created_at'`, `Name = 'name'`
- `VisualBehaviour`: `Static = 'static'`, `Ambient = 'ambient'`, `Toggle = 'toggle'`, `Usage = 'usage'`, `Random = 'random'`, `Crackable = 'crackable'`
- `VolumeBy`: `Credits = 'credits'`, `Sales = 'sales'`
- `WardrobeSort`: `FirstSeenDesc = '-first_seen_at'`, `FirstSeen = 'first_seen_at'`
- `WearColor`: `Promo = 'promo'`, `Deterministic = 'deterministic'`, `Random = 'random'`
- `WearerSort`: `ObservedDesc = '-observed_at'`, `Random = 'random'`
