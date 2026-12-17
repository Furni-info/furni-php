# Model and field reference

Generated from the SDK's classes by `tools/generate-model-reference.php`; do not edit by hand.
Every field below is a public, read-only property. A `?` type is nullable: null always has a
stated meaning (not collected, not published, unknown), never zero.

Every result (`Result`) also has `meta()` (freshness, availability, provenance…), `response()`,
`execution()` and `answeredLive()`; most models have `raw()`, the fields exactly as received.

## `Furni\Data\Achievements`

### AchievementCompletion

How many users reached each level, **over the users whose achievements are collected**: an activity-weighted subset (`meta()->population` says its size), never hotel totals.

| field | type | |
|---|---|---|
| `usersWithProgress` | `int` |  |
| `perLevel` | `array` |  |
| `maxLevelUsers` | `int` |  |
| `asOf` | `DateTimeImmutable` |  |

### AchievementDetail

One achievement (`/achievements/{id}`): its ladder, its level badges, and completion over the collected users. `completion` is null when no user's progress on it is held (`no-progress-collected`).

| field | type | |
|---|---|---|
| `summary` | `AchievementSummary` |  |
| `badges` | `list<Ref>` |  |
| `completion` | `?AchievementCompletion` |  |

- `achievementId(): int`
- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### AchievementLevel

One rung of an achievement's ladder: the score a level needs.

| field | type | |
|---|---|---|
| `level` | `int` |  |
| `requiredScore` | `int` |  |

### AchievementSummary

One achievement of a hotel's catalogue (`/achievements`). Ids are hotel-scoped: the same achievement can have different ids on different hotels.

| field | type | |
|---|---|---|
| `achievementId` | `int` |  |
| `hotel` | `Hotel` |  |
| `name` | `string` |  |
| `category` | `string` |  |
| `state` | `string` | Habbo's published state, verbatim (a free string, e.g. `enabled`). |
| `createdAt` | `?DateTimeImmutable` |  |
| `levels` | `list<AchievementLevel>` |  |
| `badgeBase` | `?string` | The level badges' common base, e.g. `ACH_RoomEntry`. |

## `Furni\Data\Badges`

### BadgeDetail

One badge (`/badges/{code}`): the summary. No groups are served here (a group's emblem is not a catalogue badge; a group's own `badge_code` is on the group). On a hotel where the code does not exist, `summary->facet` is null and `meta()->availability->group('facet')` says `badge-not-on-hotel`.

| field | type | |
|---|---|---|
| `summary` | `BadgeSummary` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### BadgeHotelFacet

A badge on one hotel: Habbo's own owner count and the rarity stamped from it, and what Furni.info observed. The official count has its own `freshness` (rechecked every 7–30 days).

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `officialOwnerCount` | `?int` | Habbo's number; null when never fetched. |
| `rarityTier` | `?RarityTier` | Stamped from the official count only; null when that was never fetched or when the published count is 0 (no tier is claimed for a badge nobody is published as holding;). |
| `observed` | `BadgeObservedCounts` |  |
| `freshness` | `Freshness` |  |

### BadgeImage

Whether a badge's art exists, and its format (null when missing).

| field | type | |
|---|---|---|
| `state` | `BadgeImageState` |  |
| `format` | `?BadgeImageFormat` |  |

### BadgeObservedCounts

What Furni.info observed of a badge on one hotel, counting only the players whose full badge set it has collected: a subset, never the hotel's total (Habbo's is `officialOwnerCount`).

| field | type | |
|---|---|---|
| `ownerCount` | `int` |  |
| `firstSeenAt` | `?DateTimeImmutable` | The first player we saw holding it, not its release. |
| `lastFirstSightingAt` | `?DateTimeImmutable` | The last time we first saw it on a player, bounded by how often badge sets are collected. |
| `earners30d` | `int` |  |

### BadgeOwner

One public player in a badge's owner sample, with our first sighting of the badge on them. With `timing->earliest` null the badge was already there at their first collection: nothing can be said about when it was earned.

| field | type | |
|---|---|---|
| `user` | `UserRef` |  |
| `firstSeenAt` | `DateTimeImmutable` |  |
| `timing` | `Timing` |  |

### BadgeSearchHit

One badge search hit (`/badges/search`), in the server's ranking: a ranked sample, not an enumeration.

Since 1.0.0-beta.2.

| field | type | |
|---|---|---|
| `code` | `string` |  |
| `name` | `?string` |  |
| `description` | `?string` |  |
| `achievement` | `?BadgeAchievement` |  |
| `image` | `?BadgeImage` |  |
| `hotels` | `list<Hotel>` |  |
| `score` | `float` | Similarity of the kept candidate, 0–1. The ranking is the server's: do not re-sort by this. |
| `matchedOn` | `BadgeMatchedOn` |  |
| `matchedName` | `string` | The name text or the code that matched. |
| `matchedHotel` | `?Hotel` | The hotel whose name matched; null when the code matched. |

### BadgeSummary

A badge (`/badges`): its identity and art, the hotels it exists on, and on a hotel context its `facet` there. `image` is null while no art mirror is held (group `image`, `badge-art-not-mirrored`).

| field | type | |
|---|---|---|
| `code` | `string` |  |
| `name` | `?string` |  |
| `description` | `?string` |  |
| `achievement` | `?BadgeAchievement` |  |
| `image` | `?BadgeImage` |  |
| `hotels` | `list<Hotel>` |  |
| `facet` | `?BadgeHotelFacet` | Only from `$client->hotel(…)->badges()`; null on a hotel where the badge does not exist. |

## `Furni\Data\Bundles`

### BundleDetail

One bundle in full (`/bundles/{code}`): its contents, releases and, on a hotel context, a valuation on that hotel.

| field | type | |
|---|---|---|
| `code` | `string` |  |
| `name` | `string` |  |
| `description` | `?string` |  |
| `furniCount` | `int` | Wire `furni_count`: distinct items. |
| `price` | `?BundlePrice` |  |
| `exclusiveCount` | `int` | Wire `exclusive_count`. |
| `firstReleaseSeenAt` | `?DateTimeImmutable` | Wire `first_release_seen_at`: a bound, never a published date. |
| `latestReleaseSeenAt` | `?DateTimeImmutable` | Wire `latest_release_seen_at`: a bound, never a published date. |
| `inShop` | `bool` | Wire `in_shop`: in the last observed (NL) catalogue. |
| `items` | `list<BundleItem>` |  |
| `releases` | `list<BundleRelease>` |  |
| `valuation` | `?BundleValuation` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### BundleItem

One distinct item in a bundle, with how many copies the bundle holds. `furni` is a reference only: the SDK never expands it into a full item (that would be one request per item); look one up yourself with `->furni()->item($item->furni)` when a page needs it.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `quantity` | `int` | Copies of this item in the bundle. |
| `isExclusive` | `bool` | Wire `is_exclusive`: obtainable only through bundles. |
| `price` | `?int` | The current price on the context's hotel, inside a valuation only; null otherwise or when unpriced. |

### BundleRelease

One release of a bundle as Furni.info knows it. There is no published release time: `timing` is a first sighting in the catalogue or an archive capture, and `timing->latest` is the bound to display. `badge` is the release badge, or null.

| field | type | |
|---|---|---|
| `timing` | `Timing` |  |
| `badge` | `?Ref` |  |

### BundleSummary

A room bundle as the list returns it (schema 08 BundleSummary).

| field | type | |
|---|---|---|
| `code` | `string` | The canonical id. |
| `name` | `string` |  |
| `furniCount` | `int` | Wire `furni_count`: distinct items. |
| `price` | `?BundlePrice` | At the last observation; null when not priced. |
| `exclusiveCount` | `int` | Wire `exclusive_count`: items obtainable only through bundles. |
| `firstReleaseSeenAt` | `?DateTimeImmutable` | Wire `first_release_seen_at`. |
| `latestReleaseSeenAt` | `?DateTimeImmutable` | Wire `latest_release_seen_at`. |
| `inShop` | `bool` | Wire `in_shop`: present in the last observed (NL) catalogue. |

### BundleValuation

A bundle's value on one hotel (group `valuation`, derived). When `complete` is false some tradeable item had no current price, so `totalValue` is a lower bound (or null), not the bundle's market value. `pricedItems` is how many items had a price.

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `totalValue` | `?int` | Wire `total_value`. |
| `complete` | `bool` |  |
| `pricedItems` | `int` | Wire `priced_items`. |

## `Furni\Data\Clothing`

### ClothingCatalog

The `catalog` group of a wearable; `acquisition` and `releaseYear` are derived estimates, null when unknown.

| field | type | |
|---|---|---|
| `listPrice` | `?ListPrice` | Wire `list_price`. |
| `acquisition` | `?Acquisition` |  |
| `releaseYear` | `?int` | Wire `release_year`: the estimated year of the item's current art, not its launch year; null when older than the estimate reaches (2014) or unknown. |

### ClothingDetail

A wearable item in full (`/clothing/{cn}`, schema 07 ClothingDetail). It is the value of `FurniData::Clothing`.

| field | type | |
|---|---|---|
| `classname` | `string` |  |
| `name` | `?string` |  |
| `nameHotel` | `?Hotel` | Wire `name_hotel`. |
| `capabilities` | `Capabilities` | The full set; `isClothing` is always true. |
| `gender` | `Gender` |  |
| `parts` | `list<ClothingPart>` |  |
| `palette` | `ClothingPalette` |  |
| `promoColors` | `list<PromoColor>` | Wire `promo_colors`. |
| `hiddenLayers` | `list<string>` | Wire `hidden_layers`. |
| `sections` | `list<string>` | Wardrobe sections the item occupies. |
| `catalog` | `ClothingCatalog` |  |
| `observations` | `ClothingObservations` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### ClothingObservations

The `observations` group of a wearable: when its catalogue entry was first observed.

| field | type | |
|---|---|---|
| `firstSeenAt` | `DateTimeImmutable` | Wire `first_seen_at`. |

### ClothingPalette

The palette a wearable's colours come from; colour ids are what figure encoding takes.

| field | type | |
|---|---|---|
| `id` | `int` |  |
| `colorable` | `bool` |  |
| `colors` | `list<PaletteColor>` |  |

### ClothingPart

One figure part a wearable maps to: part type, set id, and how many colours it takes.

| field | type | |
|---|---|---|
| `part` | `string` | Figure part type (`hr`, `ch`, `lg`, `ha`, …). |
| `setId` | `int` | Wire `set_id`. |
| `gender` | `Gender` |  |
| `colorable` | `bool` |  |
| `colorSlots` | `int` | Wire `color_slots`. |

### ClothingPartType

One figure part type (`/clothing/parts`): its code, display name and wardrobe section. `basePart` marks body parts that exist without any item (a head, a body): they are not clothing and have no classname.

| field | type | |
|---|---|---|
| `part` | `string` | The part code (`hr`, `ch`, `ha`, …). |
| `name` | `string` |  |
| `section` | `string` |  |
| `basePart` | `bool` | Wire `base_part`. |
| `colorable` | `bool` |  |
| `paletteId` | `?int` | Wire `palette_id`: the palette the part type's sets use by default (see `->figures()->palettes()`); null when the figure data gives the type none. |
| `mandatoryMale` | `bool` | Wire `mandatory.M`: a male figure must carry a set of this type. |
| `mandatoryFemale` | `bool` | Wire `mandatory.F`: a female figure must carry a set of this type. |

### ClothingPopularity

`$nl->clothing()->item($cn)->popularity()->get()`: the item's {@see Popularity}, with `meta()` (the method, the tracked population).

| field | type | |
|---|---|---|
| `popularity` | `Popularity` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### ClothingSummary

A wearable as the clothing list returns it (schema 07: FurniSummary plus `parts` and `gender`).

| field | type | |
|---|---|---|
| `classname` | `string` |  |
| `name` | `?string` |  |
| `nameHotel` | `?Hotel` | Wire `name_hotel`: the locale `name` actually uses. |
| `type` | `FurniType` |  |
| `category` | `string` |  |
| `line` | `?string` |  |
| `capabilities` | `SummaryCapabilities` |  |
| `releaseYear` | `?int` | Wire `release_year`: an estimate of the year of the item's current art (a re-exported classic reads its re-export year), not its launch year; null means older than the estimate reaches (2014) or unknown. |
| `parts` | `list<string>` |  |
| `gender` | `Gender` |  |
| `partSets` | `list<ClothingPart>\|null` |  |

### ColorStat

One colourway of an item that is actually worn, among its wearers' last observed figures.

| field | type | |
|---|---|---|
| `part` | `string` |  |
| `colorIds` | `list<int>` |  |
| `colors` | `list<string>` |  |
| `wearerCount` | `int` |  |
| `share` | `float` | Of this item's wearers. |
| `rank` | `int` |  |

### ColorStats

`$nl->clothing()->item($cn)->colors()->get()`: which colourways are worn, most worn first.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `wearerCount` | `int` |  |
| `colorways` | `list<ColorStat>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### PaletteColor

A palette colour: its id and hex value (no `#`).

| field | type | |
|---|---|---|
| `id` | `int` |  |
| `hex` | `string` |  |

### PopularEntry

One row of a hotel's most-worn (or most-owned) list.

| field | type | |
|---|---|---|
| `rank` | `int` |  |
| `furni` | `FurniSummary` |  |
| `popularity` | `Popularity` |  |

### Popularity

How widely one item is owned and worn on a hotel. `ownerCount` is the Habbos ever seen owning it (distinct players across all its sets; some have since sold or deleted it), never a per-set sum; `wearerCount` (distinct players, never more than `ownerCount` at one generation) uses each player's last observed figure; `ownerCount` is exact at the daily recount while `wearerCount` recomputes every 15 minutes, so a first-time wearer can show in the second first. Both are relative to the tracked population (`meta()->population`), and so are `ownerShare` and `oneIn`.

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `ownerCount` | `int` |  |
| `wearerCount` | `int` |  |
| `ownerShare` | `float` |  |
| `oneIn` | `?int` | "one in N" tracked players owns it, from the unrounded counts (half away from zero); null when `ownerCount` is 0. |
| `rank` | `int` | Its rank within its part type, `of` items. |
| `of` | `int` |  |
| `label` | `PopularityLabel` |  |
| `trend` | `?PopularityTrend` |  |
| `computedAt` | `DateTimeImmutable` |  |

### PopularityTrend

How the owner and wearer counts moved over the last `windowDays`.

| field | type | |
|---|---|---|
| `windowDays` | `int` |  |
| `ownerDelta` | `int` |  |
| `wearerDelta` | `int` |  |

### PromoColor

The colours a wearable's part is presented in (derived), per colour slot, with the derivation's confidence (0–1).

| field | type | |
|---|---|---|
| `part` | `string` |  |
| `colors` | `list<string>` |  |
| `colorIds` | `list<int>` | Wire `color_ids`. |
| `confidence` | `float` |  |
| `method` | `PromoColorMethod` |  |

### Wearer

One public player in an item's wearer sample: the colourway worn, as of their last sighting.

| field | type | |
|---|---|---|
| `user` | `UserRef` |  |
| `colors` | `list<string>` |  |
| `observedAt` | `DateTimeImmutable` |  |

## `Furni\Data\Crackables`

### CrackableDetail

One container's full loot table (`/crackables/{cn}`) and, on a hotel context, a valuation.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `crackCount` | `int` | Wire `crack_count`. |
| `uniqueDrops` | `int` | Wire `unique_drops`. |
| `packCount` | `int` | Wire `pack_count`. |
| `source` | `LootSource` |  |
| `observedDrops` | `?int` | Wire `observed_drops`: null in V1, never 0. |
| `lootTable` | `LootTable` | Wire `loot_table`. |
| `valuation` | `?CrackableValuation` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### CrackableSummary

A crackable container as the list returns it (schema 08 CrackableSummary).

| field | type | |
|---|---|---|
| `furni` | `Ref` | The container. |
| `crackCount` | `int` | Wire `crack_count`: cracks needed to open. |
| `uniqueDrops` | `int` | Wire `unique_drops`: distinct items across all packs. |
| `packCount` | `int` | Wire `pack_count`. |
| `source` | `LootSource` |  |
| `observedDrops` | `?int` | Wire `observed_drops`. |

### CrackableValuation

A container's value on one hotel (group `valuation`, derived from pack **contents**, not odds): the container's own price and the cheapest and dearest pack. It is not an expected return. `complete` is false when some item was unpriced; unknown values stay null.

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `containerPrice` | `?int` | Wire `container_price`. |
| `minPackValue` | `?int` | Wire `min_pack_value`. |
| `maxPackValue` | `?int` | Wire `max_pack_value`. |
| `complete` | `bool` |  |

## `Furni\Data\Decor`

### DecorCategory

A family of related floor or wallpaper patterns. `label` is generated from the texture's asset name (Habbo publishes no names for these), so it is ours, not Habbo's.

| field | type | |
|---|---|---|
| `label` | `string` |  |
| `variants` | `list<DecorVariant>` |  |

### DecorColor

One colour a decor pattern comes in: the plane `id` a RoomSpec `decor` field takes, and the `hex` the pattern's grayscale texture is tinted with (null when the content states none).

| field | type | |
|---|---|---|
| `id` | `string` |  |
| `hex` | `?string` |  |

### DecorLandscape

The landscapes the room renderer draws: skies, scenes and the animated `sprites` (texture names). A landscape id is `{sky}.{scene}`.

| field | type | |
|---|---|---|
| `skies` | `list<LandscapeSky>` |  |
| `scenes` | `list<LandscapeScene>` |  |
| `sprites` | `list<string>` |  |

### DecorVariant

One grayscale pattern texture and the colours it comes in. `tex` is the name `Render::roomTexture()` takes; a swatch is the texture times a colour's `hex`. Numbered variants of one family (`groovy1`, `groovy2`) are distinct motifs.

| field | type | |
|---|---|---|
| `tex` | `string` |  |
| `texWidth` | `int` |  |
| `texHeight` | `int` |  |
| `colors` | `list<DecorColor>` |  |

### LandscapeScene

A landscape scene: `id` is the `{scene}` half of a `{sky}.{scene}` landscape id. `layers` are its foreground textures, back to front; `defaultSky` is the sky the content pairs it with. `label` is generated (`Scene {id}`).

| field | type | |
|---|---|---|
| `id` | `string` |  |
| `label` | `string` |  |
| `layers` | `list<string>` |  |
| `texWidth` | `int` |  |
| `texHeight` | `int` |  |
| `hasItems` | `bool` |  |
| `defaultSky` | `string` |  |

### LandscapeSky

A landscape sky: `id` is the `{sky}` half of a `{sky}.{scene}` landscape id; `hex` is the background colour the room content states for it. `label` is generated (`Sky {id}`).

| field | type | |
|---|---|---|
| `id` | `string` |  |
| `label` | `string` |  |
| `tex` | `string` |  |
| `hex` | `string` |  |

## `Furni\Data\Effects`

### Effect

One entry of the effect and dance catalogue (`/effects`). `id` and `lib` are both accepted as the render endpoints' `effect=`. `hasArt` false means a render draws nothing for this effect.

| field | type | |
|---|---|---|
| `id` | `string` | Digits for an effect, `dance.N` for a dance. |
| `lib` | `string` | The asset library name. |
| `type` | `string` | The wire kind, as served (a kind the map adds later arrives unchanged). |
| `kind` | `EffectKind` |  |
| `hasArt` | `bool` |  |
| `name` | `?string` |  |
| `nameHotel` | `?Hotel` |  |
| `description` | `?string` |  |

## `Furni\Data\Events`

### Event

One event of a stream: what happened to `subject`, with `object` as the counterpart when there is one (the group joined, the friend added, the room lost), the state `before` and `after`, and when it was detected.

| field | type | |
|---|---|---|
| `id` | `string` |  |
| `type` | `EventType` |  |
| `hotel` | `Hotel` |  |
| `subject` | `Ref` |  |
| `object` | `?Ref` |  |
| `before` | `?EventState` |  |
| `after` | `?EventState` |  |
| `timing` | `Timing` |  |
| `provenance` | `EventProvenance` |  |
| `revision` | `int` | 1 as first observed; higher after a correction. Keep the highest per `id`: dedupe by `(id, revision)`. |

- `isRemoval(): bool` — A removal (`*_removed`, `*_left`, `*_lost`): it never asserts why.

### EventProvenance

Where one event comes from: its provenance kind and source (`observed`, `furni` on every stream).

| field | type | |
|---|---|---|
| `kind` | `ProvenanceKind` |  |
| `source` | `string` | `furni`, or an archive (`archive:v1`, …) for rows from an earlier collection era. |

### EventState

An event's `before` or `after`: only the fields that changed, plus enough to render the event on its own. Every field any type carries is here, and each is null when the event's type does not carry it, so read the fields of the type you matched:

| field | type | |
|---|---|---|
| `name` | `?string` |  |
| `motto` | `?string` |  |
| `level` | `?int` |  |
| `experience` | `?int` |  |
| `figure` | `?string` |  |
| `parts` | `list<OutfitPart>\|null` |  |
| `code` | `?string` |  |
| `since` | `?DateTimeImmutable` |  |
| `isAdmin` | `?bool` |  |
| `createdAt` | `?DateTimeImmutable` |  |
| `owner` | `?Ref` |  |
| `online` | `?bool` |  |

## `Furni\Data\Figures`

### FigureColor

One colour of a palette: `id` is what a figure string carries.

| field | type | |
|---|---|---|
| `id` | `int` |  |
| `hex` | `string` | RRGGBB, upper case, no `#`. |
| `index` | `int` | The display order within the palette. |
| `club` | `bool` | Needs Habbo Club. |
| `selectable` | `bool` |  |

### FigurePalette

A colour palette of the figure data (`/figures/palettes`); palette 1 holds the skin tones.

| field | type | |
|---|---|---|
| `id` | `int` |  |
| `colors` | `list<FigureColor>` |  |

### FigureSet

One set of the figure data (`/figures/sets`): what a figure string's `hr-828-45` segment names (`type` `hr`, `setId` 828). `(type, setId)` is the row's identity. The flags are the figure data's own.

| field | type | |
|---|---|---|
| `type` | `string` | The part type (`hr`, `ch`, …, including `pt` and `mc`). |
| `setId` | `int` |  |
| `gender` | `Gender` |  |
| `paletteId` | `int` | A {@see FigurePalette::$id}: where the set's colours come from. |
| `selectable` | `bool` | Offered in the editor. |
| `preselectable` | `bool` |  |
| `sellable` | `bool` |  |
| `club` | `bool` | Needs Habbo Club. |
| `colorable` | `bool` |  |
| `colorSlots` | `int` | How many colours the set takes. |
| `hiddenLayers` | `list<string>` |  |
| `parts` | `list<FigureSetPart>` |  |
| `catalogue` | `list<Ref>` |  |

### FigureSetPart

One drawn layer of a figure set.

| field | type | |
|---|---|---|
| `part` | `string` |  |
| `id` | `int` | The layer's own asset id, not the set's. |
| `colorIndex` | `int` | Which of the set's colours the layer takes (0: none). |

### OutfitPart

One worn part of a figure (OBJECTS OutfitPart), in the order the server listed it.

| field | type | |
|---|---|---|
| `part` | `string` | Figure part type: `hr`, `hd`, `ch`, `lg`, … |
| `partName` | `?string` | Display name of the part type, e.g. "Hair"; null when the figure data does not hold it. |
| `setId` | `int` |  |
| `colors` | `list<string>\|null` |  |
| `furni` | `?Ref` |  |
| `furniCandidates` | `list<Ref>` |  |
| `capabilities` | `?PartCapabilities` |  |
| `price` | `?PriceHead` |  |

- `classname(): ?string` — The catalogue classname wearing this part, or null: none, or several candidates (see {@see $furniCandidates}).

### PartCapabilities

What the item wearing an outfit part can do (OutfitPart `capabilities`, derived).

| field | type | |
|---|---|---|
| `tradeable` | `bool` |  |
| `ltd` | `bool` |  |
| `nft` | `bool` |  |

## `Furni\Data\Furni`

### Behaviours

What an avatar or another item can do with this one, as its declarations say.

| field | type | |
|---|---|---|
| `sit` | `?bool` |  |
| `lay` | `?bool` |  |
| `stand` | `?bool` |  |
| `stack` | `?bool` |  |
| `declared` | `?DeclaredBehaviours` | Per behaviour, whether furnidata declares it; `false` makes the value above "not declared", not "cannot". Null only when talking to a server older than 2026-12-17 (or an item row not yet rebuilt after it), which does not send it. |

### BundleMembership

One bundle containing the item.

| field | type | |
|---|---|---|
| `bundle` | `Ref` | `kind: bundle`; open it with the bundles family. |
| `name` | `string` |  |
| `quantity` | `int` |  |
| `furniCount` | `int` | Wire `furni_count`. |
| `price` | `?BundlePrice` |  |
| `exclusiveCount` | `int` | Wire `exclusive_count`: bundle-exclusive items in it. |
| `firstReleaseSeenAt` | `?DateTimeImmutable` | Wire `first_release_seen_at`. |

### BundleMemberships

Every bundle that includes an item (`/furni/{cn}/bundles`, every page), newest release first.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `bundleExclusive` | `bool` | Wire `bundle_exclusive`: obtainable only through bundles. |
| `bundleCount` | `int` | Wire `bundle_count`. |
| `bundles` | `list<BundleMembership>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isEmpty(): bool`

### BundlePrice

A bundle's price at its last observation.

| field | type | |
|---|---|---|
| `credits` | `int` |  |
| `diamonds` | `int` |  |

### Capabilities

The full capability set of an item, authoritative about the entity. Each flag says whether a subresource holds data; the SDK still asks the server for a requested relation even when a flag is false (a `known_empty` answer carries its own meta).

| field | type | |
|---|---|---|
| `tradeable` | `bool` |  |
| `rare` | `bool` |  |
| `ltd` | `bool` |  |
| `nft` | `bool` | The item is part of Habbo's NFT range (classname starts `nft_`, or Habbo's data marks it). It does not say the item is traded or priced anywhere. |
| `wallItem` | `bool` | Wire `wall_item`. |
| `crackable` | `bool` | `/loot` has a loot table. |
| `droppedFromCrackable` | `bool` | Wire `dropped_from_crackable`: `/loot` lists containers. |
| `craftable` | `bool` | `/recipes` has an output recipe. |
| `craftingTable` | `bool` | Wire `crafting_table`: `/recipes` has table recipes. |
| `craftingIngredient` | `bool` | Wire `crafting_ingredient`: `/recipes` has ingredient uses. |
| `inBundles` | `bool` | Wire `in_bundles`: `/bundles` is non-empty. |
| `hasRevisions` | `bool` | Wire `has_revisions`: `/revisions` has more than the baseline. |
| `hasVisual` | `bool` | Wire `has_visual`. |
| `isClothing` | `bool` | Wire `is_clothing`: `/clothing/{cn}` exists. |

### CatalogInfo

The `catalog` group of an item. `acquisition` and `releaseYear` are derived estimates from revision and catalogue history; both are null when unknown. `listPrice` is null when the item has no catalogue price.

| field | type | |
|---|---|---|
| `listPrice` | `?ListPrice` | Wire `list_price`. |
| `acquisition` | `?Acquisition` |  |
| `releaseYear` | `?int` | Wire `release_year`: the estimated year of the item's current art, not its launch year; null when older than the estimate reaches (2014) or unknown. |
| `isRare` | `bool` | Wire `is_rare`. |
| `isTradeable` | `bool` | Wire `is_tradeable`. |
| `isNft` | `bool` | Wire `is_nft`. |
| `isLtd` | `bool` | Wire `is_ltd`. |

### Category

A catalogue category with its item count (`/furni/categories`); on a hotel context, counted over that hotel's items.

| field | type | |
|---|---|---|
| `category` | `string` |  |
| `itemCount` | `int` | Wire `item_count`. |

### DeclaredBehaviours

Which behaviours the item's furnidata declares at all (`facts.behaviours.declared`).

Since 1.0.0-beta.4.

| field | type | |
|---|---|---|
| `sit` | `bool` |  |
| `lay` | `bool` |  |
| `stand` | `bool` |  |
| `stack` | `bool` |  |

### Dimensions

An item's footprint: `x` and `y` in tiles, `z` its height, which may be fractional.

| field | type | |
|---|---|---|
| `x` | `int` |  |
| `y` | `int` |  |
| `z` | `float` |  |

### DropSource

A container that can drop the item. `probability` is null unless the source publishes it.

| field | type | |
|---|---|---|
| `container` | `Ref` |  |
| `crackCount` | `int` | Wire `crack_count`. |
| `uniqueDrops` | `int` | Wire `unique_drops`. |
| `probability` | `?float` |  |
| `source` | `LootSource` |  |

### FurniDetail

The full item resource (`/furni/{cn}`, schema 06 FurniDetail): what it is, its declared facts, and which subresources hold data. The root of a `FurniItem`, and the `FurniData::Details` relation of entries and matches; either way `meta()` is the detail response's own.

| field | type | |
|---|---|---|
| `classname` | `string` |  |
| `name` | `?string` |  |
| `nameHotel` | `?Hotel` | Wire `name_hotel`. |
| `description` | `?string` |  |
| `type` | `FurniType` |  |
| `category` | `string` |  |
| `line` | `?string` |  |
| `revision` | `int` | The current asset revision. |
| `capabilities` | `Capabilities` |  |
| `catalog` | `CatalogInfo` |  |
| `facts` | `?FurniFacts` |  |
| `observations` | `FurniObservations` |  |
| `hotels` | `list<Hotel>` | The hotels whose catalogue carries the classname. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `factsAvailability(): ?GroupAvailability` — The stated availability of the `facts` group (e.g. `not_collected`), or null when none was stated.
- `isCarriedBy(Hotel $hotel): bool` — Whether the hotel's catalogue carries this item (no I/O).

### FurniFacts

The `facts` group: what the item's own asset declarations say (schema 06).

| field | type | |
|---|---|---|
| `dimensions` | `Dimensions` |  |
| `behaviours` | `Behaviours` |  |
| `directions` | `list<int>\|null` |  |
| `specialType` | `?int` | Wire `special_type`. |
| `logicType` | `?string` | Wire `logic_type`. |

### FurniListObservations

The `observations` group on a row of the catalogue list (`/furni`): the same three fields as {@see FurniObservations}, each null when Furni.info holds neither a first observation nor an archive capture of the item (the three are null together). Neither time is a release date: `earliestKnownAt` says the item **existed by** then, and it can move earlier, never later.

Since 1.0.0-beta.4.

| field | type | |
|---|---|---|
| `firstSeenAt` | `?DateTimeImmutable` | Wire `first_seen_at`: when the catalogue entry was first observed, up to four hours after publication. |
| `earliestKnownAt` | `?DateTimeImmutable` | Wire `earliest_known_at`. |
| `earliestKnownPrecision` | `?EarliestKnownPrecision` | Wire `earliest_known_precision`. |

### FurniNameRow

One hotel's localization of an item. Every value may be null: the hotel carries the item but has no numeric id, name or description for it, or the localization's confirmation time is unknown (`observedAt` is nullable in the implementation; item 4).

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `furniId` | `?int` | Wire `furni_id`: the hotel's numeric id (see `resolve()`). |
| `name` | `?string` |  |
| `description` | `?string` |  |
| `observedAt` | `?DateTimeImmutable` | Wire `observed_at`: when this localization was last confirmed. |

### FurniNames

An item's name, description and numeric id on every hotel that carries it (`/furni/{cn}/names`). Hotel-independent: one request answers for all hotels.

| field | type | |
|---|---|---|
| `classname` | `string` |  |
| `names` | `list<FurniNameRow>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `for(Hotel $hotel): ?FurniNameRow` — The row of one hotel, or null when that hotel has no row (no I/O).

### FurniObservations

The `observations` group (observed, not published). `firstSeenAt` is when the catalogue entry first entered Furni.info's catalogue, up to four hours after publication, not the item's release. `latestRevisionAt` is null when no revision time is known. `earliestKnownAt` is the earliest moment Furni.info knows the item existed (an archive may have seen it before Furni.info did; see `earliestKnownPrecision`): never a release date, and it can move earlier, never later.

| field | type | |
|---|---|---|
| `firstSeenAt` | `DateTimeImmutable` | Wire `first_seen_at`. |
| `revisionCount` | `int` | Wire `revision_count`. |
| `latestRevisionAt` | `?DateTimeImmutable` | Wire `latest_revision_at`. |
| `earliestKnownAt` | `?DateTimeImmutable` | Wire `earliest_known_at`; null when unknown. @since 1.0.0-beta.4 |
| `earliestKnownPrecision` | `?EarliestKnownPrecision` | Wire `earliest_known_precision`; null with `earliestKnownAt`. @since 1.0.0-beta.4 |

### FurniSearchHit

One furni search hit as a hotel-wide search carries it (the `/furni/search` item): the item's `summary`, its `score` (0–1 trigram similarity of the best-matching localization) and `matchedName` (the localization, or classname, that matched). `$client->furni()->search()` returns `matchedHotel` (the hotel whose name text matched; null when the classname matched). `$client->furni()->search()` returns the same hits as `FurniMatch`, which can carry relations; this one is plain data.

Since 1.0.0-beta.2.

| field | type | |
|---|---|---|
| `summary` | `FurniSummary` |  |
| `score` | `float` |  |
| `matchedName` | `string` |  |
| `matchedHotel` | `?Hotel` | Wire `matched_hotel`: the hotel whose name text matched; null when the classname matched. @since 1.0.0-beta.3 |

### FurniSummary

A catalogue entry as lists and searches return it (schema 06 FurniSummary).

| field | type | |
|---|---|---|
| `classname` | `string` |  |
| `name` | `?string` |  |
| `nameHotel` | `?Hotel` | Wire `name_hotel`: the hotel whose localization `name` uses. |
| `type` | `FurniType` |  |
| `category` | `string` |  |
| `line` | `?string` | The furniline, or null. |
| `capabilities` | `SummaryCapabilities` |  |
| `releaseYear` | `?int` | Wire `release_year`: an estimate of the year of the item's current art (a re-exported classic reads its re-export year), not its launch year; null means older than the estimate reaches (2014) or unknown. |
| `observations` | `?FurniListObservations` | The catalogue list's `observations` group (`/furni` only); null on every other list and embed. @since 1.0.0-beta.4 |

### Ingredient

One ingredient of a recipe. `price` is the current price on the context's hotel, inside a valuation only; null otherwise or when unpriced.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `quantity` | `int` |  |
| `price` | `?int` |  |

### Line

A furniline with its item count (`/furni/lines`). On a hotel context the count covers only items that hotel carries. `firstReleaseYear` is a derived estimate, null when unknown.

| field | type | |
|---|---|---|
| `line` | `string` |  |
| `itemCount` | `int` | Wire `item_count`. |
| `firstReleaseYear` | `?int` | Wire `first_release_year`: the earliest estimated art year among the line's items (not a launch year); null when none has one. |

### ListPrice

A catalogue list price (`catalog.list_price`). `nft` is null when the item has no NFT price.

| field | type | |
|---|---|---|
| `credits` | `int` |  |
| `diamonds` | `int` |  |
| `duckets` | `int` |  |
| `nft` | `?int` |  |

### LootContext

An item's crackable context (`/furni/{cn}/loot`): its loot table when it is a container, and the containers that can drop it. A meaningful object even when both are empty (`known_empty`, `no-loot-relations`). Loot pools are learned on NL (see `meta()->coverage`).

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `isCrackable` | `bool` | Wire `is_crackable`: this item is a container. |
| `lootTable` | `?LootTable` | Wire `loot_table`: null when the item is not a container. |
| `dropsFrom` | `list<DropSource>` | Wire `drops_from`: containers that can drop this item. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### LootItem

One item in a loot pack.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `amount` | `int` |  |

### LootPack

One pack a container can yield.

| field | type | |
|---|---|---|
| `items` | `list<LootItem>` |  |
| `probability` | `?float` |  |
| `observedDrops` | `?int` | Wire `observed_drops`. |

### LootTable

A container's loot table. No table is ever published by the game; see {@see LootPack} for odds.

| field | type | |
|---|---|---|
| `crackCount` | `int` | Wire `crack_count`: cracks needed to open. |
| `uniqueDrops` | `int` | Wire `unique_drops`: distinct items across all packs. |
| `packs` | `list<LootPack>` |  |
| `source` | `LootSource` |  |

### Recipe

One recipe: ingredients crafted at a table into an output. `valuation` is present only on a hotel context.

| field | type | |
|---|---|---|
| `output` | `Ref` |  |
| `outputQuantity` | `int` | Wire `output_quantity`. |
| `table` | `Ref` | The crafting table. |
| `ingredients` | `list<Ingredient>` |  |
| `valuation` | `?RecipeValuation` |  |

### RecipeContext

An item's crafting context (`/furni/{cn}/recipes`): recipes that produce it, recipes that consume it, and, for a crafting table, the table's own recipes.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `craftable` | `bool` | The item is the output of a recipe. |
| `isIngredient` | `bool` | Wire `is_ingredient`. |
| `isTable` | `bool` | Wire `is_table`. |
| `asOutput` | `list<Recipe>` | Wire `as_output`: recipes producing this item. |
| `asIngredient` | `list<Recipe>` | Wire `as_ingredient`: recipes consuming this item. |
| `tableRecipes` | `list<Recipe>` | Wire `table_recipes`: this table's own recipes. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isEmpty(): bool` — Whether no recipe involves the item (the lists are empty; availability says whether that is known).

### RecipeValuation

A recipe's value on one hotel (group `valuation`, derived). `complete` is false when any ingredient is unpriced: then `ingredientCost` is a lower bound (or null).

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `ingredientCost` | `?int` | Wire `ingredient_cost`. |
| `outputPrice` | `?int` | Wire `output_price`. |
| `complete` | `bool` |  |

### ResolveCandidate

One of the items an ambiguous `resolve()` found: the item's reference and which half of the hotel's numbering it is in.

| field | type | |
|---|---|---|
| `ref` | `Ref` |  |
| `type` | `FurniType` |  |

### Revision

One asset revision of an item (schema 06 Revision), newest first in a history.

| field | type | |
|---|---|---|
| `revision` | `int` |  |
| `timing` | `Timing` |  |
| `source` | `RevisionSource` |  |
| `changedFields` | `list<string>` | Wire `changed_fields`. |
| `state` | `RevisionState` |  |
| `assets` | `RevisionAssets` |  |
| `transition` | `?RevisionTransition` |  |
| `isBaseline` | `bool` | Wire `is_baseline`. |

### RevisionAssets

Asset digests of one revision; a digest is null when that asset is not held (e.g. no icon below ~30000).

| field | type | |
|---|---|---|
| `swfSha256` | `?string` | Wire `swf_sha256`. |
| `iconSha256` | `?string` | Wire `icon_sha256`. |
| `archived` | `bool` |  |

### RevisionDetail

One revision in full (`/furni/{cn}/revisions/{rev}`): a {@see Revision} plus the previous revision number (null on the baseline) and the field-level diff against it. Immutable once served (`closed · static` freshness).

| field | type | |
|---|---|---|
| `revision` | `int` |  |
| `previousRevision` | `?int` | Wire `previous_revision`. |
| `timing` | `Timing` |  |
| `source` | `RevisionSource` |  |
| `changedFields` | `list<string>` | Wire `changed_fields`. |
| `state` | `RevisionState` |  |
| `assets` | `RevisionAssets` |  |
| `transition` | `?RevisionTransition` |  |
| `isBaseline` | `bool` | Wire `is_baseline`. |
| `diff` | `list<RevisionDiff>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### RevisionDiff

One field's change against the previous revision; `before`/`after` are null when the value was absent.

| field | type | |
|---|---|---|
| `field` | `string` | The catalogue field: `name`, `description`, `category`, `line`, `type`, `is_rare`, `is_tradeable`. |
| `before` | `?string` |  |
| `after` | `?string` |  |

### RevisionHistory

An item's complete revision history (`/furni/{cn}/revisions`, every page), newest first.

| field | type | |
|---|---|---|
| `classname` | `string` |  |
| `revisionCount` | `int` | Wire `revision_count`. |
| `redrawCount` | `int` | Wire `redraw_count`: transitions classified `redrawn`. |
| `revisions` | `list<Revision>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isEmpty(): bool`
- `latest(): ?Revision` — The newest revision held, or null.

### RevisionState

The catalogue values as of one revision; text values are null when not held for it.

| field | type | |
|---|---|---|
| `name` | `?string` |  |
| `description` | `?string` |  |
| `category` | `?string` |  |
| `line` | `?string` |  |
| `type` | `FurniType` |  |
| `isRare` | `bool` | Wire `is_rare`. |
| `isTradeable` | `bool` | Wire `is_tradeable`. |

### RevisionTransition

How a revision changed from `fromRevision` (derived).

| field | type | |
|---|---|---|
| `kind` | `TransitionKind` |  |
| `spritesAdded` | `int` | Wire `sprites_added`. |
| `spritesRemoved` | `int` | Wire `sprites_removed`. |
| `spritesRedrawn` | `int` | Wire `sprites_redrawn`. |
| `fromRevision` | `int` | Wire `from_revision`. |

### SimilarItem

An item that resembles another (`->item($cn)->similar()`), in the server's order.

Since 1.0.0-beta.2.

| field | type | |
|---|---|---|
| `furni` | `FurniSummary` |  |
| `score` | `float` |  |
| `reasons` | `list<string>` |  |
| `price` | `?PriceHead` |  |

### SummaryCapabilities

The short capability set every furni summary carries. Capabilities are authoritative about the entity; `isClothing` is what decides whether `FurniData::Clothing` applies. The full set of fourteen is on {@see FurniDetail::$capabilities}.

| field | type | |
|---|---|---|
| `tradeable` | `bool` |  |
| `rare` | `bool` |  |
| `ltd` | `bool` |  |
| `nft` | `bool` |  |
| `isClothing` | `bool` | Wire `is_clothing`: `/clothing/{cn}` exists. |

### VisualMeta

Render metadata for one item (`/furni/{cn}/visual`): what a previewer needs before it asks for a render: directions, states with their frame counts and delays, the ids `idle` and `active` resolve to, transitions and colour variants. Items whose assets were never extracted answer `not_collected` (`assets-not-extracted`) and cannot be rendered.

| field | type | |
|---|---|---|
| `classname` | `string` |  |
| `revision` | `int` | The revision these declarations describe. |
| `behaviour` | `VisualBehaviour` |  |
| `directions` | `list<int>\|null` |  |
| `hasAnimation` | `bool` |  |
| `states` | `list<VisualState>` |  |
| `semanticStates` | `array` |  |
| `transitions` | `list<VisualTransition>` |  |
| `colorVariants` | `list<int>` |  |
| `sizes` | `list<int>` |  |
| `icon` | `bool` | A flat catalogue icon exists. |
| `tickMs` | `int` |  |

### VisualResult

An item's render metadata, or none (`not_collected`, `assets-not-extracted`: read `meta()->availability`).

| field | type | |
|---|---|---|
| `visual` | `?VisualMeta` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### VisualState

One selectable state of an item (transitions excluded): its id, whether it animates, and the frame timing.

| field | type | |
|---|---|---|
| `id` | `int` |  |
| `animated` | `bool` |  |
| `frames` | `int` |  |
| `loopTicks` | `int` |  |
| `delaysMs` | `list<int>` |  |

### VisualTransition

A transition animation: played either *into* `to` from any state (`from` null) or *out of* `from` to any state (`to` null). Null means "any state", never unknown, and the missing end is not inferred. Both ends are set only if the manifest declares both.

| field | type | |
|---|---|---|
| `from` | `?int` |  |
| `to` | `?int` |  |
| `state` | `int` |  |

## `Furni\Data\Groups`

### GroupCounts

The `counts` group of a group, from its last complete member walk (`asOf`). Private members are counted. `onlineMembers` is always null in V1: no truthful live head count exists.

| field | type | |
|---|---|---|
| `members` | `int` |  |
| `admins` | `int` |  |
| `onlineMembers` | `?int` |  |
| `asOf` | `DateTimeImmutable` |  |

### GroupDetail

One group (`/groups/{id}`): the summary, the counts of its last complete walk, and an inferred owner.

| field | type | |
|---|---|---|
| `summary` | `GroupSummary` |  |
| `counts` | `?GroupCounts` |  |
| `inferredOwner` | `?Ref` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `groupId(): string`
- `name(): string`

### GroupMember

One member of a group (`/groups/{id}/members`). Private members appear with their basic card.

| field | type | |
|---|---|---|
| `user` | `UserRef` |  |
| `isAdmin` | `bool` |  |
| `memberAccountCreatedAt` | `?DateTimeImmutable` |  |
| `since` | `DateTimeImmutable` |  |

### GroupObservations

When Furni.info saw a group: its first sighting, and the last complete member walk.

| field | type | |
|---|---|---|
| `firstSeenAt` | `DateTimeImmutable` |  |
| `memberCountAsOf` | `?DateTimeImmutable` | The last complete walk that counted the members; can be months old; null: never walked. |

### GroupSearchHit

One group search hit (`/groups/search`), in the server's ranking (similarity and size).

| field | type | |
|---|---|---|
| `group` | `GroupSummary` |  |
| `score` | `float` | Similarity, 0–1. |

### GroupSummary

A Habbo group (OBJECTS GroupSummary). Groups are known once a tracked member was seen in one.

| field | type | |
|---|---|---|
| `groupId` | `string` |  |
| `hotel` | `Hotel` |  |
| `name` | `string` |  |
| `description` | `?string` |  |
| `type` | `string` | Habbo's group type, as published (e.g. `closed`). |
| `badgeCode` | `?string` |  |
| `colours` | `list<string>` |  |
| `room` | `?Ref` | The group's room; its `name` may be null. |
| `memberCount` | `?int` |  |
| `observations` | `GroupObservations` |  |

- `groupType(): GroupType` — The type as an enum (`Unrecognized` for one Habbo added since this SDK version); `type` keeps the string as served.

### ResolvedGroup

A badge code resolved to its group (`/groups/resolve?badge=`). Only discovered groups resolve.

| field | type | |
|---|---|---|
| `ref` | `Ref` |  |
| `group` | `GroupSummary` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `groupId(): string`

## `Furni\Data\HandItems`

### HandItem

One entry of the hand-item reference (`/hand-items`): the game's own hand-item id (0–9999), the N of `action=crr=N` (carry) or `action=drk=N` (drink) on the avatar render. Since the 2026-12-17 release the id is the game's id, not the number of the art's sprite it was before (a breaking change on the server's side): an id you stored from an earlier response may now name a different item, so do not keep them.

| field | type | |
|---|---|---|
| `id` | `int` |  |
| `hasArt` | `bool` | Art in at least one mode. |
| `carryArt` | `bool` |  |
| `drinkArt` | `bool` |  |
| `modes` | `list<string>` |  |
| `name` | `?string` |  |
| `nameHotel` | `?Hotel` |  |

- `hasMode(HandMode $mode): bool` — True when the item has art in the given mode.

## `Furni\Data\Hotels`

### HotelActivity

The `activity` group of a hotel summary (schema 01 HotelActivity): tracked users seen online in the last 24 hours and 7 days, counted by the presence collection on its own clock. A count is null while the poller does not publish it; null is never zero.

| field | type | |
|---|---|---|
| `active24h` | `?int` |  |
| `active7d` | `?int` |  |
| `asOf` | `DateTimeImmutable` |  |

### HotelLane

One dataset's collection lane on a hotel (OBJECTS HotelLane). `lastSuccessAt` is the newest observation the lane produced: a liveness signal, not a health verdict.

| field | type | |
|---|---|---|
| `dataset` | `string` |  |
| `state` | `CoverageState` |  |
| `cadenceClass` | `CadenceClass` |  |
| `since` | `?DateTimeImmutable` |  |
| `lastSuccessAt` | `?DateTimeImmutable` |  |

### HotelMarket

The `market` group of a hotel summary (schema 01 HotelMarket). Not embedded in the hotel list.

| field | type | |
|---|---|---|
| `trades24h` | `?int` |  |
| `creditVolume24h` | `?int` |  |
| `pricedItems` | `int` |  |
| `openOffers` | `?int` |  |
| `asOf` | `DateTimeImmutable` |  |

### HotelPopulation

The `population` group of a hotel summary (schema 01 HotelPopulation): how many users the collection tracks. The online counts are the separate `activity` group ({@see HotelActivity}).

| field | type | |
|---|---|---|
| `trackedUsers` | `int` |  |
| `publicProfiles` | `int` |  |
| `newUsers24h` | `?int` |  |
| `asOf` | `DateTimeImmutable` |  |

### HotelSummary

One hotel as `/hotels` lists it (OBJECTS HotelSummary): its identity and which datasets are collected on it. The `population`, `activity`, `presence` and `market` groups are null unless embedded (`HotelData`), and null when embedded but not collected for this hotel.

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `name` | `string` |  |
| `domain` | `string` |  |
| `lanes` | `list<HotelLane>` |  |
| `population` | `?HotelPopulation` |  |
| `activity` | `?HotelActivity` |  |
| `presence` | `?PresenceSnapshot` |  |
| `market` | `?HotelMarket` |  |

- `lane(string $dataset): ?HotelLane` — The lane for one dataset on this hotel, if it is listed.

### PresenceOnline

How many people are online on a hotel (OBJECTS PresenceSnapshot), in three layers: `confirmed` is observed (users re-confirmed online within `windowSeconds`), `estimated` is derived (capture–recapture; null until the sample is large enough).

| field | type | |
|---|---|---|
| `confirmed` | `?int` |  |
| `estimated` | `?int` |  |
| `captureRatio` | `?float` |  |
| `windowSeconds` | `int` |  |
| `sampleSize` | `?int` |  |

### PresencePoint

One bucket of a hotel's presence series (`/presence/history`), ascending by `bucketStart`.

| field | type | |
|---|---|---|
| `bucketStart` | `DateTimeImmutable` |  |
| `bucketSeconds` | `int` | The bucket width in seconds (60, 300, 3600, 86400). |
| `openFloor` | `?int` | Mean occupancy of open public rooms; null when no room-floor sample fell in the bucket. |
| `allRooms` | `?int` | The same with locked rooms, where the hotel sums them. |
| `confirmed` | `?int` | Mean confirmed-online count; null when no presence sample fell in the bucket. |
| `estimated` | `?int` | Mean capture–recapture estimate; null when none was published (never zero). |
| `samples` | `int` | Raw samples of both series folded into the bucket. |
| `freshness` | `Freshness` |  |

- `isEmpty(): bool` — No sample of either series fell in the bucket.
- `isOpen(): bool` — The bucket's means are not final yet: `observed` until a later sample confirms it `closed`. Normally the bucket has not ended, but one that just ended stays open for a few minutes (under 10 normally, longer while collectors are down;): not an error.

### PresenceRooms

Navigator-summed room occupancy. `allRooms` is null until locked rooms can be counted.

| field | type | |
|---|---|---|
| `openFloor` | `?int` |  |
| `allRooms` | `?int` |  |
| `roomCount` | `?int` |  |

### PresenceSnapshot

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `online` | `PresenceOnline` |  |
| `rooms` | `PresenceRooms` |  |
| `timing` | `Timing` |  |
| `population` | `Population` |  |
| `method` | `Method` |  |

## `Furni\Data\Insights`

### Deal

An item listed well under its recent reference price, with the inputs behind the verdict. A computation over published statistics, not advice. `discount` is `1 − currentPrice / referencePrice`, reproducible from the row (3 decimals). `freshness` is that of `currentPrice`: a deal can be gone before the next refresh.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `currentPrice` | `int` |  |
| `referencePrice` | `int` | The interpolated median of the daily average price over the sold days of the 30 closed days, rounded to an integer. |
| `discount` | `float` |  |
| `soldDays30d` | `int` | Days with published sales in the window (at least 3). |
| `soldCount30d` | `int` |  |
| `openOffers` | `int` | The head's open-offer stock; at least 1. |
| `confidence` | `DealConfidence` |  |
| `freshness` | `Freshness` |  |
| `computedAt` | `DateTimeImmutable` |  |

### LeaderboardEntry

One rank on a hotel leaderboard. `subject` is a user, badge, room, group or clothing item (`kind: clothing`); `value` is the ranked quantity, named by `valueLabel`; `asOf` is when that value was observed for this subject (each entry has its own).

| field | type | |
|---|---|---|
| `rank` | `int` |  |
| `subject` | `Ref` |  |
| `value` | `float` |  |
| `valueLabel` | `string` | e.g. `badges`, `rating`, `members`, `wearers`, `level`, `official_owner_count`. |
| `asOf` | `DateTimeImmutable` |  |

### MarketStats

A hotel's headline market numbers (`/hotels/{hotel}/market/stats`). The `trades*` and `creditVolume*` figures are Habbo's published sold counts summed over its own day boundary: lower bounds whenever `meta()->availability->complete` is false (a closed day without a verified acquisition record). Each of the four sums is null when there is no data for its day: the boundary day (24h), or every one of the seven days (7d), has no row for the hotel in Furni.info's data, whether Habbo published nothing or Furni.info has a gap in its own archive. Null means "no data for that day", never zero, and never "there were no trades"; the answer is then also incomplete (`history-acquisition-unverified`). `openOffers` is null until every group's count was observed at the latest sweep: historical counts are never summed as current stock. `meta()->credits` carries the credit texts of archived days the sums read, available to show with the figures (not required).

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `trades24h` | `?int` |  |
| `trades7d` | `?int` |  |
| `creditVolume24h` | `?int` |  |
| `creditVolume7d` | `?int` |  |
| `pricedItems` | `int` | Heads in state `priced`: a usable current price. |
| `openEntries` | `int` | Entries in the book at the latest sweep (grouped variants plus LTD listings). |
| `openOffers` | `?int` |  |
| `activeItems24h` | `int` | Items with at least one sale in the last published day. |
| `computedAt` | `DateTimeImmutable` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### Mover

An item whose price moved over a window. `change` is relative (`(priceTo − priceFrom) / priceFrom`). `soldCountWindow` is the published sales in the window from closed days: null for `Hours24`, where no 24-hour sales fact exists (and no sales filter applies). `freshness` is that of `priceTo`.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `window` | `MoverWindow` |  |
| `priceFrom` | `int` |  |
| `priceTo` | `int` |  |
| `fromDay` | `?DateTimeImmutable` | The day `priceFrom` averages (7- and 30-day windows); null for `Hours24`. Since 1.0.0-beta.2. |
| `toDay` | `?DateTimeImmutable` | The day `priceTo` averages; null for `Hours24`. Since 1.0.0-beta.2. |
| `change` | `float` |  |
| `direction` | `MoveDirection` |  |
| `soldCountWindow` | `?int` |  |
| `freshness` | `Freshness` |  |

### TrendingItem

An item whose sales velocity (sales per day over the last 3 closed days) is rising against its own baseline (the prior 28 days).

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `velocity` | `float` |  |
| `baselineVelocity` | `float` |  |
| `acceleration` | `float` | `velocity / baselineVelocity` (2 decimals). |
| `currentPrice` | `?int` |  |
| `computedAt` | `DateTimeImmutable` |  |

### VolumeLeader

An item's published sales and credit volume over a window, and its share of the hotel's credit volume (4 decimals).

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `window` | `MoverWindow` |  |
| `soldCount` | `int` |  |
| `creditVolume` | `int` |  |
| `shareOfHotelVolume` | `float` |  |

## `Furni\Data\Market`

### GroupEntry

An ordinary item variant in the book (`kind: group`): the cheapest listing Habbo shows for it and how many listings stood behind it when last counted. Nothing about the individual listings is observable: a group has no lifetime, no closure and no `gaps`.

| field | type | |
|---|---|---|
| `variantId` | `string` | Opaque and stable per hotel (32 hex characters): key local state on it. Equals `id`. |
| `representative` | `Representative` |  |
| `offerCount` | `?int` | Listings behind the entry as observed at `countedAt`; null when never counted. |
| `countedAt` | `?DateTimeImmutable` |  |
| `kind` | `EntryKind` |  |
| `id` | `string` | A group's `variantId`, a listing's `offerId`; unique within its kind on the hotel. |
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `price` | `int` | A group's cheapest listing at the latest sweep; a listing's fixed price. |
| `firstSeenAt` | `DateTimeImmutable` | A group's current uninterrupted run started here; a listing was first seen here. |
| `lastSeenAt` | `DateTimeImmutable` | The most recent sweep that saw the entry (the latest sweep, for an open entry). |

- `classname(): string`
- `countIsCurrent(): bool` — Whether `offerCount` is the count at the latest sweep that saw the group (`countedAt` equals `lastSeenAt`). Otherwise it is a historical observation: show it with its date, never add it to a current stock figure.

### HistoryPoint

One bucket of an item's market history on one hotel (`/furni/{cn}/market/history`), ascending by `bucket`. The series is sparse: an hour with no observation (or a day without published sales) has no point, and a missing bucket is never a zero. An observed hour is always a point, even with nothing listed: `openOffers` 0 and the prices null.

| field | type | |
|---|---|---|
| `bucket` | `DateTimeImmutable` | The hour start (hourly) or the day at midnight UTC (daily) the point covers. |
| `averagePrice` | `?int` | Always null on an hourly point. |
| `soldCount` | `?int` | Always null on an hourly point; at least 1 on a daily one. |
| `creditVolume` | `?int` | Credits traded, as Habbo published it; always null on an hourly point. |
| `openOffers` | `?int` |  |
| `minPrice` | `?int` | The lowest published current price in the hour; null on a daily point. |
| `maxPrice` | `?int` | The highest published current price in the hour; null on a daily point. |
| `samples` | `?int` | Observations that fed the hour; null on a daily point. |
| `source` | `HistorySource` | Who collected the point: always `FurniInfo` on an hourly one. |
| `credit` | `?string` | The credit text to keep with an archived row (`Collected by QDave, habboapi.site`); null otherwise. Part of the data: keep it if you store or show the point. |

### ListingEntry

One limited-edition copy in the book (`kind: listing`), with listing semantics: a fixed price, the sweeps that first and last saw it, and `gaps`. A listing that leaves the book vanished; the API never says it sold. The same `offerId` seen again is the same listing.

| field | type | |
|---|---|---|
| `offerId` | `string` | Habbo's listing id. Equals `id`. |
| `serial` | `int` | The LTD serial, ≥ 1. |
| `serialOf` | `?int` | The series size on this hotel as listed. |
| `timeLeftSeconds` | `?int` | Remaining lifetime as of `lastSeenAt`: always null in V1 (not observed). |
| `gaps` | `int` | Completed sweeps between first and last sighting that did not see it (not a count of absences). |
| `kind` | `EntryKind` |  |
| `id` | `string` | A group's `variantId`, a listing's `offerId`; unique within its kind on the hotel. |
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `price` | `int` | A group's cheapest listing at the latest sweep; a listing's fixed price. |
| `firstSeenAt` | `DateTimeImmutable` | A group's current uninterrupted run started here; a listing was first seen here. |
| `lastSeenAt` | `DateTimeImmutable` | The most recent sweep that saw the entry (the latest sweep, for an open entry). |

- `classname(): string`

### LtdLine

One limited-edition line on one hotel (schema 04 `LtdLine`), built only from serials seen listed on the market. The counts are lower bounds: a serial never listed while a sweep ran is invisible. `firstSeenAt` is the first sweep that saw the line listed here, never a release or mint date.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `serialOf` | `?int` | The series size as published on the offers, on this hotel. |
| `highestSerialSeen` | `int` |  |
| `distinctSerialsSeen` | `int` |  |
| `openSerials` | `int` |  |
| `cheapestOpen` | `?int` |  |
| `firstSeenAt` | `DateTimeImmutable` |  |
| `lastSeenAt` | `DateTimeImmutable` |  |

- `classname(): string`

### MarketEvent

One market log event: an item's price or offer count changing, or one listing appearing or vanishing. `subject` is the item. A side is a {@see MarketState} (open offers, price) or, for `OfferListed`/`OfferVanished`, the listing itself (`listing`); the other side of those is null. Always read `timing`: `earliest`/`latest` bound when it happened, at the item's cadence (`scrape_diff`) or one or two sweeps (`sweep_diff`).

| field | type | |
|---|---|---|
| `id` | `string` | Opaque, sortable within the log; use it as an upsert key, never parse it. |
| `type` | `MarketEventType` |  |
| `hotel` | `Hotel` |  |
| `subject` | `Ref` |  |
| `object` | `?Ref` |  |
| `before` | `?MarketState` |  |
| `after` | `?MarketState` |  |
| `listing` | `?ListingEntry` | The listing that appeared (`OfferListed`) or vanished (`OfferVanished`). |
| `timing` | `Timing` |  |
| `provenance` | `EventProvenance` |  |
| `revision` | `int` | 1 as first observed; higher after a correction. Keep the highest per `id`: dedupe by `(id, revision)`. |

- `isRemoval(): bool` — An item went to no open offers, or a listing vanished: neither asserts a cause (sold, expired, withdrawn).

### MarketState

One side of an item-level market event: its open offers and current price (each null when the side does not carry it).

| field | type | |
|---|---|---|
| `openOffers` | `?int` |  |
| `currentPrice` | `?int` |  |

### PriceHead

One hotel's price head for one item (OBJECTS `PriceHead`): Habbo's published market figures as of the head's last **stamped** observation, with what that stamp means in `state`.

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `state` | `PriceState` |  |
| `currentPrice` | `?int` | The lowest open offer at `asOf`: ≥ 1 when `Priced`, otherwise null (never 0). |
| `averagePrice` | `?int` | Habbo's published average sold price; null when none, or when `Unknown`/`Expired`. |
| `soldCount` | `?int` | Always null in V1. |
| `openOffers` | `?int` | Open listings at `asOf`: ≥ 1 `Priced`, 0 `NoOffers`, null `Unknown`/`Expired`. |
| `freshness` | `Freshness` |  |
| `verifiedAt` | `?DateTimeImmutable` | The latest look of any outcome (`freshness.verified_at`); null while the source does not supply it. |

### PriceRow

One row of a hotel's bulk prices (schema 04 `PriceRow`): an item and its price head.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `head` | `PriceHead` |  |

- `classname(): string`

### Representative

The cheapest listing Habbo shows for a group at the latest sweep (OBJECTS `MarketEntry` `representative`). `since` is when this `offerId` most recently became the representative.

| field | type | |
|---|---|---|
| `offerId` | `string` |  |
| `price` | `int` |  |
| `since` | `DateTimeImmutable` |  |

### SerialSighting

One listing (`offerId`) of one serial of an LTD, from the first sweep that saw it to the last (schema 04 `SerialSighting`). A sighting is a listing, not an ownership record: the same serial relisted under a new `offerId` is a new sighting, and its end means it vanished, not that it sold.

| field | type | |
|---|---|---|
| `serial` | `int` |  |
| `serialOf` | `?int` |  |
| `offerId` | `string` |  |
| `price` | `int` | Fixed for the listing. |
| `firstSeenAt` | `DateTimeImmutable` |  |
| `lastSeenAt` | `DateTimeImmutable` |  |
| `open` | `bool` | Still listed at the latest sweep. |
| `gaps` | `int` | Sweeps inside the sighting that did not see the listing. |

### UnrecognizedEntry

A book entry of a kind this SDK version does not know (`kind` is `Unrecognized`). It carries the fields every kind has; the rest, and the kind as sent, are in `raw()`.

| field | type | |
|---|---|---|
| `kind` | `EntryKind` |  |
| `id` | `string` | A group's `variantId`, a listing's `offerId`; unique within its kind on the hotel. |
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `price` | `int` | A group's cheapest listing at the latest sweep; a listing's fixed price. |
| `firstSeenAt` | `DateTimeImmutable` | A group's current uninterrupted run started here; a listing was first seen here. |
| `lastSeenAt` | `DateTimeImmutable` | The most recent sweep that saw the entry (the latest sweep, for an open entry). |

- `classname(): string`

## `Furni\Data\Meta`

### BurstBucket

The live burst bucket, in cost units.

| field | type | |
|---|---|---|
| `capacity` | `int` |  |
| `remaining` | `int` |  |
| `refillPerSecond` | `float` |  |
| `fullInSeconds` | `int` |  |

### ChangelogEntry

One entry of the machine-readable contract changelog (schema 08 `ChangelogEntry`): an addition, change, deprecation (with its sunset) or removal in the Furni.info API.

| field | type | |
|---|---|---|
| `date` | `DateTimeImmutable` | The day of the change (midnight UTC). |
| `version` | `string` | The contract version tag, e.g. "v1-draft.4". |
| `kind` | `ChangelogKind` |  |
| `path` | `string` | The endpoint path or `meta.*` block concerned, e.g. "/hotels/{hotel}/presence". |
| `summary` | `string` |  |
| `breaking` | `bool` | True when a client written to the previous contract can stop working; stated on every entry. |
| `sunsetAt` | `?DateTimeImmutable` | For deprecations: when the old behaviour may stop; for a breaking removal or change: when it took or takes effect. |

### CoverageRow

One row of the coverage ledger (schema 08): whether a dataset is collected on a hotel, how often, since when, and its newest observation. An outage shows as a stale `lastSuccessAt` on a `Collected` row, never as a state.

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `dataset` | `string` |  |
| `state` | `CoverageState` |  |
| `cadenceClass` | `CadenceClass` |  |
| `cadenceSeconds` | `?int` |  |
| `since` | `?DateTimeImmutable` |  |
| `lastSuccessAt` | `?DateTimeImmutable` |  |
| `note` | `?string` |  |

- `isCollected(): bool`

### QuotaApp

The app a key belongs to (`/meta/quota`).

| field | type | |
|---|---|---|
| `id` | `int` |  |
| `name` | `string` |  |

### QuotaDaily

The daily limits in cost units. `account` is the pool shared by the account's apps; `app` is the app's own counter (null unless a cap is set); `publishable` is the publishable scope (null unless the key is a publishable key). `binding` names the layer a 429 would name next (`daily`, `app_daily` or `publishable_daily`); null while the quota store is degraded, and an open string, so a layer this SDK does not know still arrives as it was sent.

Since 1.0.0-beta.2.

| field | type | |
|---|---|---|
| `account` | `QuotaDailyScope` |  |
| `app` | `?QuotaDailyScope` |  |
| `publishable` | `?QuotaDailyScope` |  |
| `binding` | `?string` |  |

### QuotaDailyScope

One daily counter, in cost units: what the scope has used today and what is left. Both are null while Furni.info's quota store is degraded.

Since 1.0.0-beta.2.

| field | type | |
|---|---|---|
| `used` | `?int` |  |
| `remaining` | `?int` |  |

### QuotaKey

The key that made the request (`/meta/quota`). `exposure` says whether it is a secret key.

| field | type | |
|---|---|---|
| `id` | `string` |  |
| `name` | `string` |  |
| `env` | `string` |  |
| `exposure` | `string` |  |

### QuotaLimits

The limits enforced on the key. Only enforced limits appear.

| field | type | |
|---|---|---|
| `burstCapacity` | `int` |  |
| `burstRefillPerSecond` | `float` |  |
| `dailyRequests` | `int` |  |
| `streams` | `int` | Concurrent streams; 0 when the server states none (the SSE streams left V1, and the field with them). |
| `upstreamDaily` | `int` |  |
| `storedRooms` | `?int` | Composed rooms the key may keep stored; null: not enforced. |
| `accountDailyRequests` | `?int` | The account's daily pool, shared by its apps; null when the server does not state it. Since 1.0.0-beta.2. |
| `appDailyCap` | `?int` | The owner's per-app cap on the pool; null: no cap is set. Since 1.0.0-beta.2. |
| `publishableDailyRequests` | `?int` | The daily budget of the app's publishable keys; null for a secret key. Since 1.0.0-beta.2. |

### QuotaUsage

Today's usage (UTC day): requests made and cost charged.

| field | type | |
|---|---|---|
| `requests` | `int` |  |
| `cost` | `int` |  |

## `Furni\Data\Recipes`

### CraftingTable

One crafting table and **all** its recipes (`recipes()->table($cn)->get()`, every page).

| field | type | |
|---|---|---|
| `table` | `Ref` |  |
| `recipeCount` | `int` | Wire `recipe_count`. |
| `recipes` | `list<RecipeSummary>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isEmpty(): bool`
- `recipesNotRead(): bool` — Whether the server said this table's recipes have not been read yet (so an empty list proves nothing).

### RecipeDetail

The recipe for an output (`/recipes/{output}`), with every **alternative** recipe for the same output as served: the SDK never picks one or merges them. - `outputQuantity` is how many the recipe makes; each ingredient has its own `quantity`. - `valuation` is present only on a hotel context; `complete: false` means an ingredient had no   price, so `ingredientCost` is a lower bound (or null). Unknown prices stay null.

| field | type | |
|---|---|---|
| `output` | `Ref` |  |
| `outputQuantity` | `int` | Wire `output_quantity`. |
| `table` | `Ref` |  |
| `ingredientCount` | `int` | Wire `ingredient_count`. |
| `ingredients` | `list<Ingredient>` |  |
| `valuation` | `?RecipeValuation` |  |
| `alternatives` | `list<RecipeSummary>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### RecipeSummary

One recipe: ingredients crafted at a table into an output (schema 08 RecipeSummary). - `outputQuantity` is how many the recipe makes; each ingredient has its own `quantity`. - `valuation` is present only on a hotel context; `complete: false` means an ingredient had no   price, so `ingredientCost` is a lower bound (or null). Unknown prices stay null. - An output can have several recipes (at different tables, or with different ingredients); each   is its own summary, never merged.

| field | type | |
|---|---|---|
| `output` | `Ref` |  |
| `outputQuantity` | `int` | Wire `output_quantity`. |
| `table` | `Ref` | The crafting table. |
| `ingredientCount` | `int` | Wire `ingredient_count`. |
| `ingredients` | `list<Ingredient>` |  |
| `valuation` | `?RecipeValuation` |  |

### RecipeTable

A crafting table with its recipe counts (`/recipes/tables`). A count of 0 means the table's recipes have **not been read yet**, not that it cannot craft anything.

| field | type | |
|---|---|---|
| `table` | `Ref` |  |
| `recipeCount` | `int` | Wire `recipe_count`. |
| `outputCount` | `int` | Wire `output_count`. |

## `Furni\Data\Rooms`

### GroupRef

A room's group (OBJECTS GroupRef). A group never discovered (no tracked member seen in it) is a bare ref: `name` and `badgeCode` are null, and `/groups/{id}` answers `not-found` for it until a member is observed.

| field | type | |
|---|---|---|
| `id` | `string` |  |
| `hotel` | `Hotel` |  |
| `name` | `?string` |  |
| `badgeCode` | `?string` |  |

- `isDiscovered(): bool` — Whether the group was ever discovered (it has a name); an undiscovered one cannot be fetched yet.

### RatingPoint

A room's rating at one weekly sample (`/rooms/{id}/ratings`); nothing is known between samples.

| field | type | |
|---|---|---|
| `snapshotDate` | `DateTimeImmutable` |  |
| `rating` | `int` |  |
| `timing` | `Timing` |  |

### ResolvedRoom

A numeric room id resolved to its room (`/rooms/resolve?numeric_id=`). A room Furni.info did not hold is looked up live at Habbo: `answeredLive()` is then true, and the request cost more.

| field | type | |
|---|---|---|
| `ref` | `Ref` |  |
| `room` | `RoomSummary` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `roomId(): string`

### RoomDetail

One room (`/rooms/{id}`): the summary, the owner's card and a rename summary. `ownerCard` is null when the owner is not shown; the room is still served. Null says only that: never "no owner" or anything more specific. A private owner's card is Habbo's reduced card.

| field | type | |
|---|---|---|
| `summary` | `RoomSummary` |  |
| `ownerCard` | `?UserCard` | Null: the owner is not shown. |
| `renameCount` | `int` | Confirmed renames on record. |
| `previousName` | `?string` | The name before the most recent confirmed rename. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `name(): string`
- `roomId(): string`

### RoomObservations

When Furni.info saw a room.

| field | type | |
|---|---|---|
| `firstSeenAt` | `?DateTimeImmutable` | Null for a room known from a collected room list, until ownership events fill it. |
| `lastSeenAt` | `?DateTimeImmutable` |  |
| `ratingAsOf` | `?DateTimeImmutable` |  |

### RoomSearchHit

One room search hit (`/rooms/search`), in the server's ranking.

| field | type | |
|---|---|---|
| `room` | `RoomSummary` |  |
| `score` | `float` | Similarity, 0–1. |

### RoomSummary

A Habbo room (OBJECTS RoomSummary), as of the last observation of its owner's room list. Rooms carry no occupancy or visitor information, ever. `rating` is as of `observations->ratingAsOf`. `owner` is null when the owner is not shown; the room is still served. Null says only that: never "no owner", "deleted" or anything more specific.

| field | type | |
|---|---|---|
| `roomId` | `string` | The canonical id; `numericId` is the one the game client and navigator show. |
| `numericId` | `?int` |  |
| `hotel` | `Hotel` |  |
| `name` | `string` |  |
| `description` | `?string` |  |
| `owner` | `?Ref` | Null: the owner is not shown. Never read it as "no owner". |
| `group` | `?GroupRef` | Null only when the room has no group; see {@see GroupRef::isDiscovered()}. |
| `createdAt` | `?DateTimeImmutable` |  |
| `rating` | `?int` |  |
| `tags` | `list<string>` |  |
| `categories` | `list<string>` |  |
| `maxVisitors` | `?int` |  |
| `thumbnailUrl` | `?string` |  |
| `observations` | `RoomObservations` |  |

## `Furni\Data\Search`

### SearchSection

One kind's part of a hotel-wide search: at most `take` hits in that kind's own order, whether the kind's query found more than it returned, and the URL of that kind's own search for more.

Since 1.0.0-beta.2.

| field | type | |
|---|---|---|
| `items` | `list<T>` |  |
| `hasMore` | `bool` | The kind found more hits than were returned. Never a count, and not a promise that 25 more exist. |
| `searchUrl` | `string` | The kind's own search for the same text (limit 25): the way to see more. |

## `Furni\Data\Shop`

### LimitedStock

A limited offer's counters; `remaining` is as of the observation (`freshness.as_of`, up to six hours old).

| field | type | |
|---|---|---|
| `total` | `int` |  |
| `remaining` | `int` |  |

### ShopLimited

A limited-edition offer (`shop.limited`): the offer itself, how much of it has sold, and since when it is listed.

| field | type | |
|---|---|---|
| `offer` | `ShopOffer` |  |
| `soldShare` | `float` | 1 − remaining / total, as of the observation. |
| `firstSeenAt` | `DateTimeImmutable` | The first observation of this limited offer. |

### ShopOffer

A purchasable catalogue offer as last observed (NL). It can be listed on several pages at once.

| field | type | |
|---|---|---|
| `offerId` | `int` |  |
| `pages` | `list<ShopPageRef>` |  |
| `name` | `string` | A room deal or bundle's localized title ("Oogverblindende Bos Bundel"); otherwise the item's name as the hotel localizes it; the classname when no name is held. |
| `price` | `ShopPrice` |  |
| `clubLevel` | `int` | 0 is everyone. |
| `isLimited` | `bool` |  |
| `limited` | `?LimitedStock` |  |
| `canGift` | `?bool` | Null when the game did not publish it. |
| `products` | `list<ShopProduct>` |  |

- `isBundle(): bool` — Whether the offer sells several products together.

### ShopPage

A catalogue page as last observed. `pageId` belongs to one publication: the game renumbers pages when it republishes (about every other day), so keep it together with `ShopPages::$publicationObservedAt`.

| field | type | |
|---|---|---|
| `pageId` | `int` |  |
| `parentId` | `?int` |  |
| `name` | `?string` |  |
| `layout` | `string` | The game's page layout type. |
| `icon` | `?int` |  |
| `order` | `?int` | Position among its siblings. |
| `offerCount` | `int` | Offers listed on this page; an offer on several pages counts on each. |
| `children` | `list<ShopPage>\|null` |  |

- `isIndexed(): bool` — Whether the catalogue index of this page's publication is archived (its name, parent and order are known).

### ShopPageDetail

One catalogue page with its offers (`shop.pages/{id}`), from the latest observed publication. `meta()` carries the observation's age, `stale`, `page-has-no-offers` and the `page_index` group.

| field | type | |
|---|---|---|
| `page` | `ShopPage` | The page, without children. |
| `publicationObservedAt` | `DateTimeImmutable` |  |
| `offers` | `list<ShopOffer>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### ShopPageRef

A page an offer is listed on: an id of one catalogue publication, and its name (null while the catalogue index is not archived).

| field | type | |
|---|---|---|
| `pageId` | `int` |  |
| `name` | `?string` |  |

### ShopPages

The catalogue page tree (`shop.pages`), nested, or flat with `parentId` (always flat while the index is not archived). `meta()` says how old the observation is (`freshness`), whether it is overdue (`stale`, `shop-observation-overdue`) and why the names are missing (`availability->group('page_index')`).

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `publicationObservedAt` | `DateTimeImmutable` | The publication these page ids belong to. |
| `pages` | `list<ShopPage>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### ShopPresenceInterval

One stretch during which an offer for an item was in the catalogue at one price (`shop.history`), from six-hourly observations: appearance and removal are known to a window (`timing`). Only a price change closes an interval. Keyed by the **furni**: an offer selling several furni appears under each, with that furni's `amount`, and `price` stays the whole offer's. `pages` are informational: page ids renumber on every republish, so never resolve them against today's tree.

| field | type | |
|---|---|---|
| `furni` | `Ref` | The furni this interval is keyed by: always resolvable, never the offer's own code. |
| `amount` | `?int` | Units of that furni the offer sells (`anna_stool*3` is 3); `price` is not per unit. Null only from a server older than |
| `offerId` | `int` | Stable across republishes. |
| `pages` | `list<ShopPageRef>` |  |
| `price` | `ShopPrice` |  |
| `firstSeenAt` | `DateTimeImmutable` |  |
| `lastSeenAt` | `DateTimeImmutable` |  |
| `open` | `bool` | Present in the latest observation. |
| `timing` | `Timing` |  |

### ShopPrice

A shop price on the NL catalogue: credits and points; `pointType` is null exactly when `points` is 0.

| field | type | |
|---|---|---|
| `credits` | `int` |  |
| `points` | `int` |  |
| `pointType` | `?PointType` |  |

### ShopProduct

One product of an offer; a bundle has several. `item` is a furni or badge reference, null for effects, bots, pets and unmapped products.

| field | type | |
|---|---|---|
| `item` | `?Ref` |  |
| `amount` | `int` |  |
| `kind` | `ProductKind` |  |

## `Furni\Data\Users`

### BadgeAchievement

The achievement an `ACH_` badge code stands for, parsed from the code: its base (`ACH_Login`) and level (`ACH_Login100` → 100). `level` is null when the code carries no level number: unknown, never 0.

| field | type | |
|---|---|---|
| `base` | `string` |  |
| `level` | `?int` |  |

### FriendEntry

One friend on a user's list (`/users/{id}/friends`). `since` is the first sighting of the edge from either side, **not** when the friendship was made.

| field | type | |
|---|---|---|
| `user` | `UserRef` |  |
| `since` | `DateTimeImmutable` |  |

### GroupMembership

One group a user belongs to (`/users/{id}/groups`). `memberAccountCreatedAt` is the user's account creation date as member lists show it, never a join date; `since` is the first sighting.

| field | type | |
|---|---|---|
| `group` | `GroupSummary` |  |
| `isAdmin` | `bool` |  |
| `memberAccountCreatedAt` | `?DateTimeImmutable` |  |
| `since` | `DateTimeImmutable` |  |

### Outfit

A user's current figure decoded into catalogue items, with its market value on the hotel (`/users/{id}/outfit`). Each part's `price` is a full price head: switch on its `state`.

| field | type | |
|---|---|---|
| `habboId` | `string` |  |
| `figure` | `string` |  |
| `gender` | `?Gender` |  |
| `parts` | `list<OutfitPart>` |  |
| `valuation` | `?OutfitValuation` |  |
| `timing` | `Timing` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### OutfitValuation

The `valuation` group of an outfit: `current_price` summed over the parts whose head is `priced`, once per classname. Base body parts, untradeable items and parts whose head is not priced are unpriced. `total` is null when nothing is priced (never 0); `totalReason` says why.

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `total` | `?int` |  |
| `pricedParts` | `int` |  |
| `unpricedParts` | `int` |  |
| `asOf` | `DateTimeImmutable` |  |
| `totalReason` | `?OutfitTotalReason` | Why `total` is null: `no-tradeable-parts` or `no-current-prices`; null while `total` is a number. @since 1.0.0-beta.3 |

### ResolvedUser

A current name resolved to its user (`/users/resolve?name=`): the canonical reference and the basic card. Answers for private profiles too, as Habbo's own lookup does.

| field | type | |
|---|---|---|
| `ref` | `Ref` |  |
| `card` | `UserCard` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `habboId(): string`

### Session

One online session of a user (`/users/{id}/sessions`), from presence polls: both ends are accurate to `precisionSeconds` (one poll cycle, typically 95–360 s). A session shorter than one cycle is invisible, and a gap in observation can split one session in two.

| field | type | |
|---|---|---|
| `startedAt` | `DateTimeImmutable` | The first poll that saw the user online. |
| `endedAt` | `?DateTimeImmutable` | The first poll that saw the user offline; null while the session is open. |
| `durationSeconds` | `?int` |  |
| `timing` | `Timing` |  |
| `precisionSeconds` | `int` |  |

- `isOpen(): bool`

### UserAchievement

A user's progress on one achievement (`/users/{id}/achievements`), as of `observedAt`. Scores only ever undercount, and only achievements with progress are listed.

| field | type | |
|---|---|---|
| `achievement` | `Ref` | `kind: achievement`; its id is hotel-scoped. |
| `name` | `?string` | Null when the catalogue does not hold the achievement: never a placeholder. |
| `category` | `?string` |  |
| `level` | `int` |  |
| `score` | `int` |  |
| `maxLevel` | `?int` |  |
| `nextLevelScore` | `?int` | The score the next level needs; null at the top. |
| `observedAt` | `DateTimeImmutable` |  |

### UserBadge

One badge a user holds (`/users/{id}/badges`), named in the hotel's language.

| field | type | |
|---|---|---|
| `badge` | `Ref` |  |
| `name` | `?string` |  |
| `description` | `?string` |  |
| `achievement` | `?BadgeAchievement` | For achievement badges: the achievement and level. |
| `rarityTier` | `?RarityTier` | From the hotel's official owner count; null when that was never fetched. |
| `firstSeenAt` | `DateTimeImmutable` |  |
| `timing` | `Timing` |  |
| `selected` | `bool` | Showcased on the profile. |

- `code(): string` — The badge code, e.g. `ACH_Login100`.

### UserCard

A user's basic card (OBJECTS UserCard): what Habbo shows for every user, private or not.

| field | type | |
|---|---|---|
| `habboId` | `string` |  |
| `hotel` | `Hotel` |  |
| `name` | `string` |  |
| `figure` | `string` |  |
| `motto` | `string` |  |
| `gender` | `?Gender` |  |
| `online` | `?bool` | True or false as last observed; null means online presence could not be determined (a private profile, or a public status not confirmed for 24 h): unknown, never offline. |
| `memberSince` | `?DateTimeImmutable` |  |
| `profileVisible` | `bool` | False: a private profile. The stored flag, re-checked at least every ~30 days. |
| `observations` | `UserObservations` |  |

### UserCollected

The `collected` group of a profile: when each deep dataset was last collected; null = never.

| field | type | |
|---|---|---|
| `profileAt` | `?DateTimeImmutable` |  |
| `badgesAt` | `?DateTimeImmutable` |  |
| `roomsAt` | `?DateTimeImmutable` |  |
| `achievementsAt` | `?DateTimeImmutable` |  |

### UserCounts

The `counts` group of a profile. Each count is as of its own dataset's collection, and null when that dataset is not collected for the user: null is never zero. `friends` is also null when the list is hidden or empty (`indeterminate`).

| field | type | |
|---|---|---|
| `friends` | `?int` |  |
| `groups` | `?int` |  |
| `badges` | `?int` |  |
| `rooms` | `?int` |  |
| `asOf` | `?DateTimeImmutable` | The newest stamp that fed a served count; null when no count is served. |

### UserObservations

When Furni.info saw a user (OBJECTS UserCard `observations`). Sightings, never Habbo's own dates: `firstSeenAt` is the first sighting, not the account's creation (`memberSince` on the card). The online-derived fields, `lastSeenOnlineAt` and `activityClass`, are null when online presence could not be determined (a private profile, or a public status not confirmed for 24 hours): unknown, never "inactive".

| field | type | |
|---|---|---|
| `firstSeenAt` | `DateTimeImmutable` |  |
| `lastSeenAt` | `?DateTimeImmutable` | The latest observation of any kind, including collections that carry no card fields. |
| `lastSeenOnlineAt` | `?DateTimeImmutable` |  |
| `lastChangedAt` | `?DateTimeImmutable` | The latest accepted change to a card field (confirmed by two sightings). |
| `visibilityCheckedAt` | `?DateTimeImmutable` | When `profileVisible` was last checked (at least every ~30 days). |
| `activityClass` | `?ActivityClass` | Null when online presence could not be determined: unknown, never inactive. |

### UserPresence

Whether a user is online now (`/users/{id}/presence`): the cheap poll target.

| field | type | |
|---|---|---|
| `habboId` | `string` |  |
| `online` | `?bool` | Null: the API does not know; never read it as offline. |
| `lastSeenOnlineAt` | `?DateTimeImmutable` |  |
| `sessionStartedAt` | `?DateTimeImmutable` | The first poll that saw the current session; up to one poll cycle after the real login. |
| `timing` | `Timing` |  |
| `tracking` | `PresenceTracking` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### UserProfile

A user's profile (`/users/{id}`, schema 02 UserProfile): the card, plus the deep groups where they were collected.

| field | type | |
|---|---|---|
| `card` | `UserCard` |  |
| `progression` | `?UserProgression` |  |
| `selectedBadges` | `list<Ref>\|null` | The up to five showcased badges (BadgeRef), in display order. |
| `counts` | `?UserCounts` |  |
| `collected` | `?UserCollected` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `groupState(UserGroup $group): ?GroupAvailability` — What the server said about one deep group: why it is null (`not_collected` and its reason), or that it is partial (`complete` false). Null when the server stated nothing for it.
- `habboId(): string`
- `isPrivate(): bool` — A private profile: only the reduced card is served (the stored flag, re-checked at least every ~30 days).
- `name(): string`

### UserProgression

The `progression` group of a profile: Habbo's level fields, from the last profile collection. Each value is null when Habbo published none (a known null), never 0.

| field | type | |
|---|---|---|
| `level` | `?int` |  |
| `levelPercent` | `?int` |  |
| `experience` | `?int` |  |
| `starGems` | `?int` |  |
| `lastAccessAt` | `?DateTimeImmutable` |  |
| `asOf` | `DateTimeImmutable` |  |

### UserRef

A user as a row of someone else's list shows them (OBJECTS UserRef with figure, motto, gender and online): a friend, a group member. Private users appear in exactly this shape too.

| field | type | |
|---|---|---|
| `id` | `string` | The user's `habbo_id`. |
| `hotel` | `Hotel` |  |
| `name` | `string` |  |
| `figure` | `string` |  |
| `motto` | `string` |  |
| `gender` | `?Gender` |  |
| `online` | `?bool` | As last observed; null means online presence could not be determined (a private profile, or a public status not confirmed for 24 h): unknown, never offline. |

### UserSearchHit

One user search hit (`/users/search`, the contract's SearchHit), in the server's ranking. A hit on a former name says so (`matchedOn`, `matchedName`), so a page can show "formerly …".

| field | type | |
|---|---|---|
| `user` | `UserCard` |  |
| `matchedOn` | `MatchedOn` |  |
| `matchedName` | `string` | The name that matched: the current one, or the former one. |
| `score` | `float` | Similarity, 0–1. The ranking also weighs activity: never re-sort by this alone. |

### WardrobeItem

Something a user was seen wearing (`/users/{id}/wardrobe`): a ledger of first sightings, so items since sold or deleted stay listed, and there is no last-seen date. `firstSeenAt` is when it was first seen worn, never when it was acquired.

| field | type | |
|---|---|---|
| `furni` | `?Ref` |  |
| `furniCandidates` | `list<Ref>` |  |
| `part` | `string` |  |
| `setId` | `int` |  |
| `colors` | `list<string>\|null` |  |
| `firstSeenAt` | `DateTimeImmutable` |  |
| `wornNow` | `bool` | In the current confirmed figure. |

## `Furni\Meta`

### Availability

Can this data be served right now, and if not, why?

| field | type | |
|---|---|---|
| `state` | `AvailabilityState` |  |
| `reason` | `?string` |  |
| `detail` | `?string` |  |
| `complete` | `bool` |  |
| `groups` | `array` |  |
| `reasonCode` | `?AvailabilityReason` |  |
| `completenessReason` | `?AvailabilityReason` | Why the served set is incomplete; null when `complete` is true. |

- `group(string $name): ?GroupAvailability`
- `isAvailable(): bool`
- `isKnownEmpty(): bool`
- `isStale(): bool` — Data is present but older than the dataset's published critical threshold.

### Coverage

Which hotels a dataset is collected on, since when, and how often. Describes the dataset, not this response. Present only when the dataset is not collected on every hotel, or has a start date that matters.

| field | type | |
|---|---|---|
| `dataset` | `string` |  |
| `hotels` | `list<Hotel>` |  |
| `since` | `?DateTimeImmutable` |  |
| `cadenceClass` | `CadenceClass` |  |
| `note` | `?string` |  |
| `oldestAvailable` | `?DateTimeImmutable` |  |

- `covers(Hotel $hotel): bool`

### Freshness

How fresh the served data is.

| field | type | |
|---|---|---|
| `asOf` | `DateTimeImmutable` |  |
| `asOfKind` | `AsOfKind` |  |
| `cadenceClass` | `CadenceClass` |  |
| `cadenceSeconds` | `?int` |  |
| `nextExpectedAt` | `?DateTimeImmutable` |  |
| `ageSeconds` | `int` |  |
| `groups` | `array` |  |

- `group(string $name): ?GroupFreshness`

### GroupAvailability

Availability of one field group. A group that is `not_collected` is `null` in `data`, never an object of nulls. On a list, `complete` false means the group is there for some items only: `reason` explains every item whose group is `null`.

| field | type | |
|---|---|---|
| `state` | `AvailabilityState` |  |
| `reason` | `?string` |  |
| `detail` | `?string` |  |
| `complete` | `bool` |  |
| `reasonCode` | `?AvailabilityReason` |  |

### GroupFreshness

The reduced freshness of one field group.

| field | type | |
|---|---|---|
| `asOf` | `DateTimeImmutable` |  |
| `asOfKind` | `AsOfKind` |  |
| `cadenceClass` | `CadenceClass` |  |
| `cadenceSeconds` | `?int` |  |

### Meta

The `meta` block of a Furni.info response: everything the server says *about* the data. Blocks this SDK version does not model are kept in {@see raw()}.

| field | type | |
|---|---|---|
| `generatedAt` | `DateTimeImmutable` |  |
| `hotel` | `?Hotel` |  |
| `freshness` | `Freshness` |  |
| `provenance` | `Provenance` |  |
| `availability` | `Availability` |  |
| `coverage` | `?Coverage` |  |
| `population` | `?Population` |  |
| `page` | `?PageInfo` |  |
| `method` | `?Method` |  |
| `credits` | `array` | Credit texts of every archived day a figure derived from daily history read (`/market/stats`, `/insights/*`;); `[]` when none or not derived from history. Available to show with the figure; not required. |

### Method

The versioned method behind a derived resource. Numbers from different method versions are not comparable.

| field | type | |
|---|---|---|
| `name` | `string` |  |
| `version` | `string` |  |
| `url` | `?string` |  |

### PageInfo

Pagination facts for one page.

| field | type | |
|---|---|---|
| `count` | `int` |  |
| `limit` | `int` |  |
| `nextCursor` | `?string` |  |
| `prevCursor` | `?string` |  |
| `total` | `?int` |  |

- `hasMore(): bool`

### Population

The subset a derived statistic or ranking was computed over. Anything that shows a rank, percentile or count should be able to show this scope.

| field | type | |
|---|---|---|
| `scope` | `string` |  |
| `size` | `int` |  |
| `of` | `?int` |  |
| `share` | `?float` |  |
| `asOf` | `?DateTimeImmutable` |  |
| `note` | `?string` |  |

### Provenance

Where values come from: a default kind plus per-field and per-group exceptions. Field paths are dotted (`catalog.release_year`, `revisions.timing`).

| field | type | |
|---|---|---|
| `default` | `?ProvenanceKind` |  |
| `fields` | `array` |  |
| `groups` | `array` |  |
| `source` | `?string` |  |

- `of(string $path): ?ProvenanceKind` — The provenance of one field path: an exact field override, else its group's, else the default.

### Ref

A reference to another entity. `id` is the canonical identifier (a classname for furni and clothing, a code for bundles and badges). `name` is display text at response time; it is never an identifier. A badge reference also carries `image`: whether the badge's art exists (null on every other kind).

| field | type | |
|---|---|---|
| `kind` | `RefKind` |  |
| `id` | `string` |  |
| `hotel` | `?Hotel` |  |
| `name` | `?string` |  |
| `image` | `?BadgeImage` | A badge's art state and format; null on any other kind. @since 1.0.0-beta.3 |

### Timing

When something happened, as far as observation can tell. The true time lies in `[earliest, latest]`. A null `earliest` means the lower bound is unknown; do not infer one.

| field | type | |
|---|---|---|
| `detectedAt` | `DateTimeImmutable` |  |
| `occurredAt` | `?DateTimeImmutable` |  |
| `basis` | `TimingBasis` |  |
| `earliest` | `?DateTimeImmutable` |  |
| `latest` | `DateTimeImmutable` |  |

## `Furni\Results`

### Page

One page of a paginated query, from `->page(limit:, cursor:)`. Pure data: it holds no client and can never fetch anything. To continue, ask the query again, and only when there is more: `cursor: null` means "the first page", so an unguarded call would start over:

| field | type | |
|---|---|---|
| `hasMore` | `bool` | Whether a following page exists (`nextCursor !== null`). A short or empty page can still have more. |
| `nextCursor` | `?string` |  |
| `total` | `?int` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `emptiness(): ?Emptiness` — What an empty list means: null when it is not empty. `KnownEmpty` only when the server said so (`known_empty`); every other empty answer is `Indeterminate`, so a hidden friend list or a partial member list is never read as "none".
- `first(): mixed`
- `isEmpty(): bool`
- `last(): mixed`
- `map(callable $fn): array`

### Relation

One relation of one result, with its state always inspectable. Pure data: reading it never makes a request, and it serializes with its state.

| field | type | |
|---|---|---|
| `key` | `UnitEnum` |  |
| `state` | `RelationState` |  |

- `availability(): Availability|GroupAvailability|null` — The availability the server stated for it (a response's, or an embedded group's), if any.
- `failure(): ?RelationFailure` — In allowPartial() mode: the request failure that made it unavailable.
- `isLoaded(): bool`
- `reason(): ?string` — Why it is not loaded (for NotApplicable and Unavailable), in words.
- `value(): object` — The value, or the state's exception: `RelationNotLoadedException` (not requested), `RelationNotApplicableException`, or `DataUnavailableException` (with what the server said).
- `valueOrNull(): ?object`

### RelationFailure

A serializable account of a relation request that failed in `allowPartial()` mode: enough to log and support it (the exception type, message, status and Furni.info request id), without keeping the live exception (which is not safely serializable).

| field | type | |
|---|---|---|
| `exception` | `string` |  |
| `message` | `string` |  |
| `status` | `?int` |  |
| `requestId` | `?string` |  |

### ResultList

The results of a bounded query, fetched eagerly: iterable, countable, pure data. Collection methods (`first()`, `map()`…) read elements; unlike a query's terminals they never make requests.

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `emptiness(): ?Emptiness` — What an empty list means: null when it is not empty. `KnownEmpty` only when the server said so (`known_empty`); every other empty answer is `Indeterminate`, so a hidden friend list or a partial member list is never read as "none".
- `first(): mixed`
- `isEmpty(): bool`
- `last(): mixed`
- `map(callable $fn): array`

### ResultMap

The results of a multi-get (`getMany()`, `findMany()`), keyed by the requested id: pure data, iterable in request order, never any I/O.

- `get(string $id): mixed`
- `has(string $id): bool` — Whether a result was found for this id.
- `keys(): array`
- `missing(): array`

## `Furni\Results\Bundles`

### Bundle

A room bundle found by exact lookup (`get()`/`find()` by code): its full `detail`. `BundleData::Details` is always loaded here (the root is the detail) and never costs a request.

| field | type | |
|---|---|---|
| `detail` | `BundleDetail` |  |
| `code` | `string` | The canonical id. |
| `name` | `string` | Localized to the context's hotel. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

### BundleEntry

A room bundle found by enumeration (the bundle list). The root is its `summary`; `detail` is available through `with(BundleData::Details)`. An entry shares its page's `meta()`, `response()` and `execution()`.

| field | type | |
|---|---|---|
| `summary` | `BundleSummary` |  |
| `code` | `string` | The canonical id. |
| `name` | `string` | Localized to the context's hotel. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

## `Furni\Results\Clothing`

### ClothingEntry

A wearable found by enumeration (the clothing list). The root is its `summary`; `detail` is available through `with(ClothingData::Details)`. An entry shares its page's `meta()`, `response()` and `execution()`.

| field | type | |
|---|---|---|
| `summary` | `ClothingSummary` |  |
| `classname` | `string` |  |
| `name` | `?string` | Localized to the context's hotel. |
| `nameHotel` | `?Hotel` | Wire `name_hotel`: the locale `name` actually uses. |
| `gender` | `Gender` | The gender the item is declared for; `U` is unisex. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

### ClothingItem

A wearable found by exact lookup (`get()`/`find()` by classname): its full `detail`. `ClothingData::Details` is always loaded here (the root is the detail) and never costs a request.

| field | type | |
|---|---|---|
| `detail` | `ClothingDetail` |  |
| `classname` | `string` |  |
| `name` | `?string` | Localized to the context's hotel. |
| `nameHotel` | `?Hotel` | Wire `name_hotel`: the locale `name` actually uses. |
| `gender` | `Gender` | The gender the item is declared for; `U` is unisex. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

## `Furni\Results\Crackables`

### Crackable

A crackable container found by exact lookup (`get()`/`find()` by classname): its full `detail`. `CrackableData::Details` is always loaded here (the root is the detail) and never costs a request.

| field | type | |
|---|---|---|
| `detail` | `CrackableDetail` |  |
| `furni` | `Ref` | The container. |
| `classname` | `string` | The container's classname (`furni->id`). |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

### CrackableEntry

A crackable container found by enumeration (the crackable list). The root is its `summary`; `detail` is available through `with(CrackableData::Details)`. An entry shares its page's `meta()`, `response()` and `execution()`.

| field | type | |
|---|---|---|
| `summary` | `CrackableSummary` |  |
| `furni` | `Ref` | The container. |
| `classname` | `string` | The container's classname (`furni->id`). |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

## `Furni\Results\Decor`

### RoomDecor

The room decor catalogue (`/render/room/decor`): every floor pattern, wallpaper pattern and landscape the room renderer can draw, as ids a RoomSpec `decor` field accepts, each with the grayscale texture it is tinted from (fetch one with `Render::roomTexture($tex)`). Keyless, global (no hotel), cost 0. The catalogue lists exactly what the renderer resolves: an id missing here is not an id it knows. Category labels are generated, not Habbo's.

| field | type | |
|---|---|---|
| `floor` | `list<DecorCategory>` |  |
| `wall` | `list<DecorCategory>` |  |
| `landscape` | `DecorLandscape` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

## `Furni\Results\Events`

### EventDelta

One catch-up of a stream (`EventWatch::poll()`): the events detected since the watermark, oldest first, and where the next catch-up starts. Events in the overlap repeat from one poll to the next: key them on `id`.

| field | type | |
|---|---|---|
| `events` | `list<T>` |  |
| `since` | `?Watermark` | The watermark this poll started from; null for the first, full walk. |
| `watermark` | `?Watermark` | Where the next poll starts; null only when no event was ever served. |

## `Furni\Results\Figures`

### DecodedFigure

A decoded figure (`/figures/{figure}`, schemas 08 FigureDecoded).

| field | type | |
|---|---|---|
| `figure` | `string` |  |
| `gender` | `?Gender` | Inferred from the parts; null when they do not settle it. |
| `parts` | `list<OutfitPart>` |  |
| `unknownParts` | `list<string>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isFullyResolved(): bool` — Whether every segment of the input was resolved.
- `part(string $type): ?OutfitPart` — The first part of a type (`hr`, `ch`, …), or null when the figure has none.

### EncodedFigure

An encoded figure (`/figures/encode`, schemas 08 FigureEncoded).

| field | type | |
|---|---|---|
| `figure` | `string` |  |
| `parts` | `list<OutfitPart>` |  |
| `unresolved` | `list<string>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isComplete(): bool` — Whether every requested item was encoded.
- `part(string $type): ?OutfitPart` — The first part of a type (`hr`, `ch`, …), or null when the figure has none.

## `Furni\Results\Furni`

### FurniDelta

One complete delta walk of the catalogue (`furni()->watch($since)->poll()`): every entry whose catalogue entry or revision changed after `since`, once per classname, and the watermark to start the next poll from.

| field | type | |
|---|---|---|
| `entries` | `list<FurniEntry>` |  |
| `watermark` | `Watermark` | Pass it to the next `watch()`; store it with `toString()`. |
| `since` | `?Watermark` | The watermark this walk started from; null for a first, full walk. |
| `pages` | `int` | Pages walked. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isEmpty(): bool`

### FurniEntry

One item found by enumeration: a catalogue page or stream, `take(n)->list()`, `first()`, the upcoming list, or a line's items. The root is its `summary`; relations come from `with()`.

| field | type | |
|---|---|---|
| `observations` | `?FurniListObservations` | The catalogue list's `observations` group (`/furni`, `sort=first_seen`); null on every other list. @since 1.0.0-beta.4 |
| `summary` | `FurniSummary` |  |
| `discoveredAt` | `?DateTimeImmutable` | Upcoming entries only (wire `discovered_at`): when the catalogue entry was first observed. |
| `colorCount` | `?int` | Upcoming entries only (wire `color_count`): stack-marker colour variants (`classname*N`). |
| `classname` | `string` |  |
| `name` | `?string` | Localized to the context's hotel, or the catalogue's authoritative language. |
| `nameHotel` | `?Hotel` | Wire `name_hotel`: the locale `name` actually uses (a fallback shows here). |
| `type` | `FurniType` |  |
| `category` | `string` |  |
| `line` | `?string` | The furniline, or null. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `ref(): Ref` — A reference for navigation; `->furni()->item($result)` also accepts the result itself.
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

### FurniItem

One item found by exact lookup (`get()`, `find()`, `getMany()`): its full `detail` plus the relations requested with `with()`.

| field | type | |
|---|---|---|
| `detail` | `FurniDetail` |  |
| `classname` | `string` |  |
| `name` | `?string` | Localized to the context's hotel, or the catalogue's authoritative language. |
| `nameHotel` | `?Hotel` | Wire `name_hotel`: the locale `name` actually uses (a fallback shows here). |
| `type` | `FurniType` |  |
| `category` | `string` |  |
| `line` | `?string` | The furniline, or null. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `ref(): Ref` — A reference for navigation; `->furni()->item($result)` also accepts the result itself.
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

### FurniMatch

One ranked search match (`->search($q)`): the matched item's `summary`, its `score` (0–1 trigram similarity of the best-matching localization) and `matchedName` (the localization, or classname, that matched) and `matchedHotel` (the hotel whose name text matched, null when the classname matched). Relations come from `with()`.

| field | type | |
|---|---|---|
| `summary` | `FurniSummary` |  |
| `score` | `float` |  |
| `matchedName` | `string` | Wire `matched_name`. |
| `matchedHotel` | `?Hotel` | Wire `matched_hotel`: the hotel whose name text matched; null when the classname matched. @since 1.0.0-beta.3 |
| `classname` | `string` |  |
| `name` | `?string` | Localized to the context's hotel, or the catalogue's authoritative language. |
| `nameHotel` | `?Hotel` | Wire `name_hotel`: the locale `name` actually uses (a fallback shows here). |
| `type` | `FurniType` |  |
| `category` | `string` |  |
| `line` | `?string` | The furniline, or null. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `ref(): Ref` — A reference for navigation; `->furni()->item($result)` also accepts the result itself.
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

### ResolvedFurni

A hotel's numeric furni id resolved to its classname (`/furni/resolve`).

| field | type | |
|---|---|---|
| `kind` | `RefKind` | `Furni` or `Clothing` (a wearable referenced as a furni). |
| `classname` | `string` | Wire `id`: the classname. |
| `name` | `?string` | Localized to the hotel; null when it has no name there. |
| `hotel` | `Hotel` |  |
| `type` | `FurniType` | `Floor` or `Wall`: which half of the hotel's numbering `furniId` is in (floor and wall items are numbered separately). |
| `furniId` | `int` | Wire `furni_id`: the hotel's numeric id that was resolved. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

## `Furni\Results\Hotels`

### HotelEntry

One hotel as the hotel list returns it.

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `name` | `string` |  |
| `domain` | `string` |  |
| `summary` | `HotelSummary` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `lanes(): array`
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

### HotelList

The nine hotels, in the API's fixed order.

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `emptiness(): ?Emptiness` — What an empty list means: null when it is not empty. `KnownEmpty` only when the server said so (`known_empty`); every other empty answer is `Indeterminate`, so a hidden friend list or a partial member list is never read as "none".
- `first(): mixed`
- `for(Hotel $hotel): ?HotelEntry` — The entry for one hotel. No I/O.
- `isEmpty(): bool`
- `last(): mixed`
- `map(callable $fn): array`

### HotelPresence

A hotel's live presence (`$nl->presence()->get()`): the snapshot's fields, with its `meta()`. `meta()->availability` is `stale` (`confirmation-overdue`) when the newest confirmation is more than five minutes old; the values are still served.

| field | type | |
|---|---|---|
| `hotel` | `Hotel` |  |
| `online` | `PresenceOnline` |  |
| `rooms` | `PresenceRooms` |  |
| `timing` | `Timing` |  |
| `population` | `Population` |  |
| `method` | `Method` |  |
| `snapshot` | `PresenceSnapshot` | The same data as the `HotelData::Presence` embed. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

## `Furni\Results\Market`

### BookSnapshot

One consistent walk of a sweep-based collection (`offers()->snapshot()`, `ltd()->snapshot()`): every page carried the same `meta.freshness.as_of`, so the set is one sweep's, without the duplicates or gaps a walk across a rollover can have (a cursor is a position, not a snapshot).

| field | type | |
|---|---|---|
| `asOf` | `DateTimeImmutable` | The sweep every page described. |
| `restarts` | `int` |  |
| `pages` | `int` |  |
| `complete` | `bool` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `emptiness(): ?Emptiness` — What an empty list means: null when it is not empty. `KnownEmpty` only when the server said so (`known_empty`); every other empty answer is `Indeterminate`, so a hidden friend list or a partial member list is never read as "none".
- `first(): mixed`
- `isEmpty(): bool`
- `last(): mixed`
- `map(callable $fn): array`

### FurniMarket

One item's price heads across hotels (`/furni/{cn}/market`): one head per hotel on which the item has ever had one, whatever its state, in hotel order. A hotel where it never had one is absent ({@see on()} returns null), never a head of nulls.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `hotels` | `list<PriceHead>` |  |

- `classname(): string`
- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `head(?Hotel $hotel): ?PriceHead` — One hotel's head, or null when the item was never priced there.
- `isEmpty(): bool`
- `on(Hotel $hotel): ?PriceHead` — The head on one hotel, or null when the item has never had one there.

### ItemBook

One item's open book on one hotel (`/furni/{cn}/market/offers`, every page): its grouped variants for an ordinary item, or its individual listings with serials for a limited edition. An item's entries are all of one kind.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `limitedEdition` | `bool` | Whether the entries are LTD listings (wire `ltd` is an object) rather than groups. |
| `serialOf` | `?int` | The series size on this hotel (wire `ltd.serial_of`); null for groups or when unknown. |
| `offerCount` | `?int` |  |
| `cheapest` | `?int` |  |
| `offers` | `list<MarketEntry>` |  |

- `classname(): string`
- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isEmpty(): bool`

### MarketHistory

One item's market history on one hotel (`/furni/{cn}/market/history`, every page of the window), ascending by bucket. See {@see HistoryPoint} for what a point means at each resolution.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `resolution` | `HistoryResolution` |  |
| `points` | `list<HistoryPoint>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

### PriceDelta

One complete delta walk of a hotel's prices (`prices()->watch($since)->poll()`): every head whose `freshness.as_of` is later than `since`, once per classname, and the watermark to start the next poll from.

| field | type | |
|---|---|---|
| `rows` | `list<PriceRow>` |  |
| `watermark` | `Watermark` | Pass it to the next `watch()`; store it with `toString()`. |
| `since` | `?Watermark` | The watermark this walk started from; null for a first, full walk. |
| `pages` | `int` | Pages walked. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isEmpty(): bool`

### SerialHistory

Every serial of an LTD seen listed on one hotel (`/furni/{cn}/market/serials`, every page), with the stretch each listing was seen. History starts at `meta()->coverage->since`.

| field | type | |
|---|---|---|
| `furni` | `Ref` |  |
| `hotel` | `Hotel` |  |
| `serialOf` | `?int` |  |
| `distinctSerialsSeen` | `int` | Serials ever seen listed: a lower bound on the number in existence. |
| `sightings` | `list<SerialSighting>` |  |

- `classname(): string`
- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isEmpty(): bool`

### Watermark

Where the next delta starts: the `changed_since` a `watch()` sends. It is the previous complete walk's oldest `meta.freshness.as_of` minus the collection's overlap (60 s for prices, 300 s for the catalogue), never a client clock. Store it between polls as a string:

| field | type | |
|---|---|---|
| `asOf` | `DateTimeImmutable` |  |

- `max(Watermark $other): Watermark` — The later of two watermarks: both are safe starts, so the later one repeats less.
- `toString(): string`

## `Furni\Results\Meta`

### CoverageLedger

The coverage ledger (`/meta/coverage`, keyless): one row per hotel and dataset. Every `meta->coverage` block elsewhere is a projection of it.

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `emptiness(): ?Emptiness` — What an empty list means: null when it is not empty. `KnownEmpty` only when the server said so (`known_empty`); every other empty answer is `Indeterminate`, so a hidden friend list or a partial member list is never read as "none".
- `first(): mixed`
- `isEmpty(): bool`
- `last(): mixed`
- `map(callable $fn): array`

### Health

Public liveness (`/meta/health`, keyless). `Degraded` means at least one headline dataset is stale or unavailable; the coverage ledger says on which hotels.

| field | type | |
|---|---|---|
| `api` | `HealthStatus` |  |
| `datasets` | `array` |  |
| `checkedAt` | `DateTimeImmutable` |  |

- `dataset(string $name): ?DatasetHealth`
- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `isOk(): bool`

### Quota

The caller's full limit picture and live usage (`/meta/quota`): the source of truth for the budget. Keyed, cost 0, `private, no-store`: the SDK never caches it, so every `get()` asks the server. For a free, local reading use `$client->rateLimits`.

| field | type | |
|---|---|---|
| `app` | `QuotaApp` |  |
| `key` | `QuotaKey` |  |
| `tier` | `string` | The key's tier name: an open string (read limits from `$limits`, not from the name). |
| `limits` | `QuotaLimits` |  |
| `burst` | `BurstBucket` |  |
| `usageToday` | `QuotaUsage` |  |
| `daily` | `?QuotaDaily` | The daily counters per scope (account pool, app cap, publishable keys); null from a server that does not state them. Since 1.0.0-beta.2. |
| `resetsAt` | `DateTimeImmutable` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).

## `Furni\Results\Recipes`

### Recipe

A recipe found by exact lookup (`get()`/`find()` by output classname): its full `detail`. `RecipeData::Details` is always loaded here (the root is the detail) and never costs a request.

| field | type | |
|---|---|---|
| `detail` | `RecipeDetail` |  |
| `output` | `Ref` | What the recipe makes. |
| `table` | `Ref` | The crafting table. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

### RecipeEntry

A recipe found by enumeration (the recipe graph or a table's recipes). The root is its `summary`; `detail` is available through `with(RecipeData::Details)`. An entry shares its page's `meta()`, `response()` and `execution()`.

| field | type | |
|---|---|---|
| `summary` | `RecipeSummary` |  |
| `output` | `Ref` | What the recipe makes. |
| `table` | `Ref` | The crafting table. |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `loaded(UnitEnum $key): bool` — Whether a relation was requested and loaded (no I/O).
- `relation(UnitEnum $key): Relation` — The relation and its state (no I/O). A relation this result type does not declare is a programming error.

## `Furni\Results\Search`

### HotelSearch

The best few matches of each kind for one hotel (`$nl->search('ana')->get()`), grouped by kind. There is no ranking across kinds: do not merge the sections or compare a user's score with a room's.

Since 1.0.0-beta.2.

| field | type | |
|---|---|---|
| `users` | `SearchSection<UserSearchHit>\|null` |  |
| `groups` | `SearchSection<GroupSearchHit>\|null` |  |
| `rooms` | `SearchSection<RoomSearchHit>\|null` |  |
| `furni` | `SearchSection<FurniSearchHit>\|null` |  |
| `badges` | `SearchSection<BadgeSearchHit>\|null` |  |
| `requested` | `list<SearchKind>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
- `section(SearchKind $kind): ?SearchSection` — One kind's section, or null when it was not requested or could not be served.
- `unavailable(): array` — The requested kinds that could not be served (failed, or out of time). The call still succeeded: the other sections are good. Retry the call, or the kind's own search, for these.

## `Furni\Results\Users`

### UserAchievements

A user's progress on every achievement with progress (`/users/{id}/achievements`, every page), with the total score as collected at the same time. `meta()` and `response()` are the first page's.

| field | type | |
|---|---|---|
| `totalScore` | `?int` | Null when Habbo did not report one. |
| `achievements` | `list<UserAchievement>` |  |

- `deprecation(): ?Deprecation` — The deprecation notice the response carried, or null (see {@see Deprecation}).
