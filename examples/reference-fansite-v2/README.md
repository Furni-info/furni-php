# Furni Club V2: the Furni.info SDK reference fansite as ordinary PHP pages

The same fansite as [the first version](../reference-fansite/), written to be read. Each page is
one PHP file in `public/` that does four things, top to bottom:

**read the input → call the SDK → handle the result → render HTML.**

It adds furni **autocomplete** to the search box on every page, and the **market** (S2): an item's
prices, offer book and serials, a hotel's price table with live updates, its open book and its LTD registry.
And **Habbos, groups and rooms** (S3): a Habbo's card, level, outfit and lists, a group with its
members, a room with its weekly ratings. And **hotels** (S5): who is online on each hotel, in three
layers, with an hourly or daily chart. And **histories** (S4): what changed on a Habbo, a group and a
room, a Habbo's online sessions, and the hotel's activity feed. And **search** (S6): Habbos, groups and
rooms by name. And the **shop** (S9, Habbo.nl only): its pages, offers, limited offers and an item's
time in the catalogue, always as last observed. And **badges, wear and leaderboards** (S7): a hotel's
badges with their counts kept apart, a badge's holders, how widely a clothing item is worn, the most
worn clothing, and six leaderboards that each say whom they rank. And the
**market log and movers** (S8a): what changed on a hotel's market, each change as a window, and
the biggest price moves over a day, a week or a month. And an item's **price history** (S8): hourly asking
prices and stock, and Habbo's daily published prices with each relayed day's credit. And a **live market
ticker** that follows Furni.info's feed (S8b). And a **publishable-key demo**: a price card the browser
draws by asking the API itself.

## Start here

A path through this site, in the order that works for someone new to the SDK:

1. **Run it in sample mode** (next section). No key, no network: every page works on a small sample
   dataset, and every page says so.
2. **Click through it**: the homepage, an item (`/item.php?cn=throne`), that item's market
   (`/item-market.php?cn=throne`) and a hotel (`/hotel.php`). On `/habbo.php` the sample Habbos are listed by id.
3. **Read one page.** Start with `public/market-log.php` or `public/habbo.php`. Each does the same four
   things in order: read the input, call the SDK, handle the result, render HTML. The words a page uses
   live in `lib/`, one file per area.
4. **Open "How this page works"** at the bottom of any page. It prints the page's own code and what the
   SDK calls cost, so what you read is what ran.
5. **Run the tests** (`composer test`) and break one: the wording tests show which sentences are
   guarded and why.
6. **Go live** with your own key (see *Live mode* and *Configuration*): copy `config.example.php`,
   switch the mode, and watch the same pages answer from the real API.

The *S1* to *S10* labels in this file and in [docs/FEATURE-MAP.md](docs/FEATURE-MAP.md) are the SDK's
slices, one per area of the API (S1 the catalogue, S2 the market, S3 Habbos, groups and rooms, and so on).
Each section below says which one it uses.

**You need:** PHP 8.2 or newer with the JSON extension, Composer, and Node 18 or newer for the JavaScript
tests. Live mode also needs an API key from Furni.info; nothing else does.

## Run it

```bash
cd examples/reference-fansite-v2
composer install
composer serve        # http://127.0.0.1:8090/   (V1 uses 8080: both can run at once)
composer test         # PHPUnit (the site over HTTP, in fixture mode), then node --test on
                      # tests/js/autocomplete.test.cjs, market-live.test.cjs, market-log.test.cjs, presence-chart.test.cjs and embed.test.cjs
```

Without a `config.local.php`, the site runs in **fixture mode**: a small sample dataset, offline,
labelled on every page. `composer test` needs Node 18 or newer for the JavaScript tests. The test files
are named explicitly, because newer Node versions don't accept a directory for `--test`.

**Live mode:** copy `config.example.php` to `config.local.php` (git-ignored) and set
`'mode' => 'live'`.
- Inside the SDK repository, `'api' => ['env_file' => __DIR__.'/../../.env']` reuses the existing
  credentials and Cloudflare Access headers without copying them.
- On Windows (untested on Linux CI), also set `'ca_bundle'` (Git's `ca-bundle.crt`); `bin/serve.php` passes it to PHP,
  and TLS is always verified.
- A live failure shows an error page. The site never swaps in sample data.
- `'dev' => ['request_log' => true]` writes a line per API request to `var/measure/requests.log`:
  the page, operation, status, cache, dispatches, cost and time, never a URL or a name. It doesn't
  cap anything and keeps concurrent calls concurrent; `dispatch_cap` is the capped harness.

**How it gets the SDK:** a Composer path repository to this repository, installed into V2's own
`vendor/`, resolved for PHP 8.2. The same arrangement as V1, but V2 has its own copy and doesn't use
V1's code.

## Configuration

Everything is optional: with no `config.local.php` the site runs on sample data. Copy
`config.example.php` to `config.local.php` (git-ignored) to change anything. Keep keys out of both:
use the environment or a dotenv file. No page prints a key, a header or a token.

| Setting (`config.local.php`) | Environment variable | What it does |
|---|---|---|
| `mode` | | `fixture` (sample data, offline) or `live` (the real API; a failure is an error page, never sample data) |
| `api.key`, `api.base_url`, `api.headers` | `FURNI_API_KEY`, `FURNI_API_BASE_URL`, `FURNI_API_HEADERS` (JSON) | The API key and where to send it. Headers are only for a host that needs extra ones. Order: this file, then the environment, then the dotenv file |
| `api.env_file` | | A dotenv file to read the above from, such as the SDK repository's `.env` |
| | `FURNI_FEED_TOKEN` | The app's **feed token** (`ft_…`) for the Live market page. Environment or dotenv only: a token in `config.local.php` is ignored |
| | `FURNI_PUBLISHABLE_KEY` | A **publishable key** (`pk_…`) for the embed demo. Environment or dotenv only, and only a `pk_` key is ever put in a page |
| `render_proxy` | | `true` (live mode only) sends picture addresses through this site's image proxy, `render-proxy.php`, which fetches renders server-side through the SDK (keyless, image routes only, the API's own host). It is for testing a protected API host that browsers can't reach; production points pictures straight at the API |
| `erasure_dir` | | Where the erasure job keeps the erased Habbos' ids, its position and its last run (default `var/erasures`) |
| | `FURNI_STUDIO_SAVE` | `1` turns on saved rooms in the room studio (a keyed write, cost 3, the app's stored-room quota). Off by default; then only this site's own forms with their token work |
| `hotel` | | The default hotel (`nl`, `com`, `de`, `es`, `fr`, `fi`, `it`, `br`, `tr`) |
| `images` | | `render` (the default: the SDK's `render()` builders: stills, @2x, avatars from the card's own figure) or `off`. The old value `furni-v0` now means `render` |
| `featured_bundle` | | The bundle the homepage shows |
| `ca_bundle` | | PHP's CA bundle, where PHP ships without one (Windows; untested on Linux CI) |
| `analytics.umami_website_id` | `FURNI_UMAMI_WEBSITE_ID` | Off by default. A UUID turns on cookie-free Umami analytics: pages load `/umami/script.js` from their own origin (the web server relays `/umami/*`), with `data-exclude-search` and `data-do-not-track`. Anything that is not a UUID is ignored |
| `profile` | | `production` for a public deployment: live only, the public API, no extra headers, no `render_proxy`, no `dev.*`, the guard on with public-traffic numbers. Asking for any of those is a setup error that names it. See `config.example.php` |
| `var_dir` | `FURNI_CLUB_VAR_DIR` | Where the site writes (cache, guard state, logs, feed, erasures, picture cache): absolute and writable; default `var/` beside the code |
| `feed_dir` | | Where the Live market page keeps its feed position (default `var/feed`) |
| `dev.timing`, `dev.request_log`, `dev.dispatch_cap`, `dev.retries` | | Development only: autocomplete timing, a line per API request (never a URL or a name), a hard cap on real requests, and retries off |

An API key is read-only here: V2 only reads. A feed token only names your app on the feed; it is
attribution, not a secret, but it is kept out of pages and logs like a key.

## Where things are

```text
public/            one file per page — start reading here
  index.php          the homepage (three independent sections, concurrently)
  furni.php          the catalogue: filters, sort, cursor pages
  item.php           one furni, with()->allowPartial() and relation checks (including its market price)
  item-market.php    one furni's market: price per hotel, the offer book, an LTD's serials, its price history (hourly and daily)
  market.php         a hotel's price table, sorted by the API, with opt-in live updates
  market-delta.php   the live-update endpoint (JSON), calling prices()->watch()->poll()
  market-log.php     a hotel's market log, newest first, each change as a window; an opt-in check for newer ones
  market-log-delta.php  that check's endpoint (JSON), calling events()->watch()->poll()
  movers.php         a hotel's biggest price moves over 24 hours, 7 days or 30 days
  live-market.php    a hotel's live market ticker: one poll() of the feed per view, with the feed's attribution
  book.php           a hotel's open offer book: variants and limited-edition copies, filtered by the API
  ltd.php            a hotel's LTD registry: one line per limited edition, counts as lower bounds
  market-stats.php   a hotel's market overview: trades and credits over the last closed day and the week, lower bounds when days are unconfirmed
  deals.php, trending.php, volume.php   items listed under their recent price, items selling faster than their own pace, and volume leaders
  habbo.php          a Habbo by exact name or id: card, level and counts, outfit, previews of their lists
  habbo-friends.php, habbo-badges.php, habbo-groups.php, habbo-rooms.php   a Habbo's full lists
  habbo-history.php  a Habbo's timeline, by kind
  habbo-sessions.php a Habbo's online sessions
  activity.php       a hotel's activity feed over public profiles
  search.php         search Habbos, groups or rooms by name, in the server's order
  shop.php           the shop's page tree as last observed (Habbo.nl)
  shop-page.php      one shop page and its offers; a renumbered page says so
  shop-offers.php    the shop's offers, filtered and sorted by the API
  shop-limited.php   limited offers, with the share sold and what was left
  shop-history.php   an item's stretches in the shop, at each price
  badges.php         the badges on a hotel: Habbo's count and the collected count, never added together
  badge.php          one badge: three counts, each with its own date, and a sample of its holders
  clothing.php       one clothing item's wear: ever seen owning it and seen wearing it, apart; its label, colourways, wearers
  clothing-popular.php  the hotel's popular clothing, by body part, by seen wearing or ever seen owning
  leaderboards.php   six boards, each ranking only what Furni.info has collected or discovered
  group.php          a group (by id or badge code), its members and who came and went
  room.php           a room (by id or the game's room number), its weekly ratings, names and owners
  hotels.php         the nine hotels: who is online on each, in one request
  hotel.php          one hotel: online now, the online chart, its Habbos, market and collection
  bundles.php, bundle.php, crafting.php, recipes.php, recipe.php, table.php, about.php
  suggest.php        the autocomplete endpoint (JSON), calling the SDK's ranked search
  embed.php          a price card drawn in the browser with a publishable key, and why a secret key never goes there
  render-proxy.php   the image proxy for a protected API host (off unless `render_proxy` is on, live mode only)
  erasure.php        how this site handles erasure: what it keeps, what the job does, the last run
  embed-api.php      sample mode only: a stand-in for the API's market route (CORS, 403 forbidden-origin)
  assets/            site.css, site.js (picture fallback), autocomplete.js, market-live.js, market-log.js, presence-chart.js, embed.js, fonts, favicon
bin/erasures-sync.php  the erasure job, run daily from cron: records erased Habbos and deletes what this site kept about them (src/Erasure)
bootstrap.php      autoloader + "any uncaught exception becomes a friendly error page"
lib/functions.php  config, furni_client(), feed_client(), current_hotel(), input(), url(), furni_image(), describe_failure()
lib/html.php       page_start()/page_end(), cards, pager, problem boxes, error pages, how_this_page_works()
lib/market.php     the market's words: price_head_view(), availability_notes(), price_row(), group_listings()
lib/social.php     the words for Habbos, groups, rooms and search: social_notes(), group_note(), social_count(), rows, avatar(), search_notes()
lib/hotel.php      the words for a hotel: hotel_notes(), hotel_group_note(), presence_layers(), and presence_chart()
lib/events.php     the words for histories: event_when(), event_sentence(), event_rows(), event_list(), sessions
lib/shop.php       the words for the shop: shop_price(), shop_when(), shop_notes(), rows, shop_tree()
lib/stats.php      the words for badges, wear and boards: badge_counts(), sample_line(), popularity_facts(), board_words()
lib/marketlog.php  the words for the market log and movers: event_window(), market_event_sentence(), mover_row()
lib/insights.php   the words for the market overview, deals, trending and volume: insight_notes(), insight_population(), deal_row()
src/LiveMarket.php the Live market ticker's memory between views: feed position and events, applied by (id, revision)
src/Fixtures/      fixture mode (sample API and sample feeds; test tooling, pages never refer to it)
                   (habbo.php names UserFixtures' sample ids in preview mode only, so they can be found)
src/Dev/           development-only: the dispatch cap and the request log
fixtures/          sample data
tests/             PHPUnit tests and tests/js (Node)
docs/              FEATURE-MAP.md, AUTOCOMPLETE-MEASUREMENT.md, REVIEW-NOTES.md, LIVE-READINESS.md
var/               cache, logs, measurement counters (git-ignored, outside public/)
```

**"How this page works"** at the bottom of each page prints that page's own code: the lines
between `// [how-this-page-works]` and `// [/how-this-page-works]` in the page file. It shows the
code that actually ran, including its error handling, plus the SDK's `execution()` counts. It can't
drift from what runs.

## Autocomplete

- The browser asks `/suggest.php?q=…&hotel=…`. That page calls
  `furni_client()->hotel($hotel)->furni()->search($q)->take(8)->list()` with the server-side key,
  and returns only a name, classname, category, link and picture per suggestion. No key or header
  reaches the browser.
- It asks after 2+ characters and 250 ms without typing, with at most one request in flight.
- Changing the text or the hotel, or pressing Escape, makes pending work obsolete at once: old
  suggestions disappear, and a late answer is never shown.
- Nothing is retried, neither by the browser nor by the SDK: `suggest.php` asks with
  `withProfile()` set to no retries. After "busy" (a 429), the box pauses for the server's
  Retry-After.
- Aborting an obsolete browser request may not stop the PHP process, or the API request it already
  sent, so it isn't counted as a quota saving. The debounce is the safeguard.
- Keyboard: arrows move through suggestions, Enter opens the chosen one, Enter with none chosen
  submits the full search. Escape closes the list and keeps the text; nothing pending can reopen it
  until you type again. The listbox follows the ARIA combobox pattern.
- Without JavaScript, the box is an ordinary search form.
- `'dev' => ['timing' => true]` shows a timing line under the box. It also adds `timing` to the
  JSON: SDK and handler milliseconds, dispatches, cache status, cost and Cache-Control. It contains
  no credentials. See [docs/AUTOCOMPLETE-MEASUREMENT.md](docs/AUTOCOMPLETE-MEASUREMENT.md) for the
  live measurements.

Fixture scenarios for testing without quota:
- a two-character search waits 600 ms and others 60 ms (so "dr" then "dra" can answer out of order);
- `slow` waits 2 s;
- `zzfail` answers 503;
- `zzbusy` answers 429 with Retry-After 5;
- `zzburst` (429, Retry-After 1), `zzflaky` (502) and `zzdown` (no response) are failures the SDK
  would normally retry. Suggestions don't;
- `/item.php?cn=sample_partial_chair` has a failing crafting relation;
- `sample_outage`, `sample_down` and `sample_flaky` fail whole pages (the last one after the SDK's
  usual retry);
- with `FURNI_CLUB_FIXTURE_LOG=/path/file` set, every request that reaches the sample API is logged
  there (the tests count dispatches this way).

## Market

Each hotel is its own economy, so every market call starts from a hotel context, and credits are
never compared across hotels.

- **`item-market.php?cn=…`** fetches every hotel's price head and this hotel's book with
  `concurrentlySettled()`. A limited edition's book leads to a second round: its serial sightings and its
  line in the LTD registry. Each part fails on its own, in its own section; only "not found" stops
  the page.
- **`item.php`** adds `FurniData::Market` to its `with()`: this hotel's head as one fact
  (`$item->market->head()`, null when never priced here).
- **`market.php`** is one page of the hotel's price heads. The API sorts them, putting heads
  without a price last in both price orders; the site never re-sorts. There is no "change" column
  or sort: what moved is on `movers.php`, and one item's past prices are on its page (below).
- **`book.php`** is one page of the hotel's open book: each ordinary item's variants (cheapest
  listing, listings behind it) and each limited-edition copy, filtered by kind and price and sorted
  by the API. A page is a position in a live book, not a snapshot, so across a sweep an offer can
  appear twice or not at all; `offers()->snapshot()` reads one consistent sweep but walks the
  whole book, which a browsing page doesn't need. Each request costs 3 quota units.
- **`ltd.php`** is one page of the hotel's LTD registry: per line, the serials seen, the highest
  seen, what is listed now and from what price, and when it was first seen listed here. Every
  count is a lower bound (a serial never listed during a sweep is invisible) and "first seen" is
  never a release date. Each line links to its item's serials. Each request costs 2 quota units.

**Two layers of state, never mixed** (`lib/market.php`):
- A head's own state is on every row. *Priced* shows the lowest open offer. *No offers*, *Stock
  unknown* ("not zero, and not 'no offers'") and *Expired* show no price at all, never 0. A state
  the site doesn't know yet shows "Unavailable".
- The answer's availability is one note above the block: stale (with its reason), incomplete
  (with what is missing), known empty (with why), not collected, or not covered. An ordinary
  item's book lists its variants (grouped offers, served since 22 November 2026). Where the API
  doesn't hold them it answers "not collected", and a hotel whose book isn't swept answers "not
  covered": the page says which, never "no offers", and never "try again" for something that
  isn't an outage.
- Other honesty rules in the copy: a group's count from an earlier sweep is shown with its date
  and never added up as stock; a serial that left the book "vanished" (the API never says it
  sold); LTD counts are lower bounds.

**Live updates** (`assets/market-live.js`, `market-delta.php`):
- They are off until the visitor turns them on. Then the page asks for a delta every minute,
  one request at a time, and not while the tab is hidden.
- The first watermark is the page's own `as_of` minus 60 seconds, and after that each delta's.
  No clock decides what has changed. A failed delta keeps the old watermark, nothing is retried
  early, and "busy" waits for Retry-After.
- The endpoint returns a fresh `<tr>` (from the same `price_row()` as the page) for each changed
  row the page shows; other changes are only counted. Rows keep the order they were loaded in.
- An expiry keeps the head's old stamp, so it never arrives in a delta. While updates are on, the
  page therefore reloads in full every ten minutes (and stays live).
- **Cost:** every visitor with live updates on costs at least one request (cost 3) a minute, and
  their watermarks differ, so they don't share the cache. That's acceptable for a reference site
  with updates off by default. A busy site should run one shared watch per hotel on the server (a
  cron job storing the table and its watermark) and let browsers read that.
  Measured on NL (2026-11-24): a delta covering about three minutes held 2,129 heads in 3 requests,
  of which 2 were rows the page showed. A sweep restamps every head it re-observes, price changed
  or not, and a delta can't be narrowed to the rows on screen, so a page pays for the whole hotel's
  restamps.

**Fixture mode** answers the market from the SDK's own `Furni\Testing\MarketFixtures`, which the
SDK validates against the contract:
- prices: NL in every state and FR stale (`/market.php?hotel=fr`), with NL's delta sequence for
  live updates;
- the open book: NL with a variant and a copy (and a next page), its listings only (`kind=ltd`),
  ordinary items "not collected" (`kind=ordinary`), and DE stale and incomplete;
- the LTD registry: NL's one line;
- items: `throne` (priced on NL, COM and FI; two grouped variants, one counted earlier), the LTD
  `wf_ltdproto_act_toggle_state` (listings, serials and its registry line; on DE a stale,
  incomplete book), and `hc_chr` (never priced; its book keeps the "not collected" sample);
- anything without a sample answers "unavailable", never another hotel's or item's data.

## An item's price history

`item-market.php` ends with a "Price history" section, one request, with two tabs (`?history=daily`
asks for daily instead of hourly, never both).

- **Hourly** is asking prices and stock: the lowest and highest asking price Furni.info saw in the hour,
  the open offers at its last look, and how many looks fed it. Habbo publishes sales per day only, so an
  hour never shows a sold, average or volume figure.
- **A missing hour is never 0.** Looks within the item's own cadence (an item looked at every six hours has
  no point in the five between) are joined; a longer stretch with no look breaks the line and is listed,
  worded "no look". An hour Furni.info looked at with nothing listed is a real point with no price and 0
  offers. A window with no asking price draws no chart and says so.
- **The axis is zoomed to the window** and says where it starts, so a price that moves 5% doesn't read
  as flat. The table under the chart has every value. If the price head above was seen after the chart's
  latest closed hour, both times are said side by side.
- **Daily** shows the average price Habbo published for each closed day, its sales, volume and offers.
  A day with no point had no published sales: the line breaks and the table says so. **A day relayed from
  habboapi.site carries its credit**: the credit is shown exactly as served in the day's row,
  on its (hollow) marker and once in a list under the chart; a relayed day with no credit says only the
  site, and no name is ever invented. Hourly points never carry one.
- Why a history can be missing is said from the answer: running late, not collected for this hotel, not
  looked at in this window, or no daily history for this hotel yet.

**Fixture mode** answers from the SDK's `MarketFixtures`: a week of hourly points for `throne` with a gap and
a quiet hour, stale FR, TR not collected, `hc_chr` never observed, and `MarketFixtures::DAILY_ITEM`
(`chair_daily`) for the daily chart with its relayed and uncredited days.

## The live market ticker

`live-market.php?hotel=nl` shows the latest events from the hotel's `market_events` **feed**, newest first.

- **How:** `market()->events()->follow()` is a blocking loop for a worker, which a page can't run. Each
  page view runs one `poll()` from a saved position instead (`src/LiveMarket.php`, in `var/feed/`), applies
  what is new by `(id, revision)` (so a batch delivered twice changes nothing, a correction replaces an older
  revision and a retraction removes one) and shows the last 100. A worker would iterate the follower; the
  rest is the same.
- **It starts at the latest batch** the first time, so the page shows what happened after it was first
  opened, and says so rather than "nothing happened".
- **Three outcomes, never mixed:** nothing published yet (said as that, and as saying nothing about the
  market), a look that didn't reach the feed ("couldn't look just now": what is shown is older), and a feed
  the SDK refuses to read because its head names batches on another host. The last is a guard, not a bug:
  the SDK sends credentials only to the API's own host.
- **The feed's attribution is always shown** beside the list ("Market events from Furni.info", linked), as
  its terms ask. The page prints the object the feed served, and the documented wording if it served none.
- **The feed token** (`FURNI_FEED_TOKEN`, environment or dotenv only) names your app on the feed. It never
  appears in a page, a log or the saved position. Without it the page says the site isn't set up for the
  live feed.
- **Cost:** a view costs one head request at most (the head is cached, so views seconds apart share it) and
  nothing against the API quota.

**Fixture mode** follows the SDK's scripted `FeedServer` on a fixed clock: NL has two batches with a
correction and a retraction, FR's head fails, TR's head names batches on another host, and the others have
nothing yet. Each test run keeps its own feed directory.

## Publishable keys in the browser

`embed.php` draws a furni price card in the visitor's browser, which asks the API directly with a
**publishable key** (`pk_…`). The SDK isn't involved in that request: it sets no `Origin` and is for servers.

- **A publishable key may be public; a secret key (`sk_…`) never may.** It has an allow-list of origins
  that browsers check, can only read, and has its own, lower limits. The card asks `/meta/quota` (which
  costs nothing) and prints what the API says those limits are; no number is typed into the page.
- **The server decides what goes in the page.** The key comes from `FURNI_PUBLISHABLE_KEY` (environment or
  dotenv only), and only a key `KeyExposure::fromKey()` reads as publishable is put in the HTML. Anything
  else, an `sk_` key included, is refused and never echoed.
- **The card says what happened:** the price, offers and time, or 403 `forbidden-origin` (naming the page's
  origin), 401, 429, or "the browser couldn't read an answer", which is what a blocked cross-origin request
  looks like. The browser code (`assets/embed.js`) is tested with Node.
- **Fixture mode** has a stand-in API at `embed-api.php` that answers the preflight, CORS and
  `forbidden-origin` the documented way, with two sample keys (`?key=elsewhere` shows the refusal) and a
  sample secret key that answers from anywhere, to show why it must stay on the server.
- A live check needs a key with this site's address among its origins, and an API host that browsers can
  reach.

## Habbos, groups and rooms

Users, groups and rooms are per hotel, like the market. Every page about a Habbo, a group or a
room is marked **noindex** (a robots meta and `X-Robots-Tag`), and a Habbo's avatar is an
**initials disc**: Habbo's own imager is never hotlinked (Furni.info's renders will replace it).

- **`habbo.php?name=…`** resolves the exact current name first (`users()->find()`; a name
  Furni.info doesn't hold is looked up live at Habbo, at a higher cost, and the page says so).
  **`?id=…`** goes straight to the profile.
- **A private profile is the card only.** The profile answers for everyone, but every part of a
  private Habbo is refused (`PrivateProfileException`), so the page asks for none: one request.
- Otherwise the outfit, badges, friends, groups and rooms are fetched together with
  `concurrentlySettled()` (six requests in all), each failing in its own place. The outfit shows
  each worn item's market price on this hotel, with the S2 wording.
- **`habbo-friends.php`, `-badges`, `-groups`, `-rooms`**: the full lists, filtered and sorted by
  the API. Each fetches the profile first, for the name and to skip a private Habbo's list.
- **`group.php`**: the group and its members together. A name or account sort above the API's
  member bound falls back to newest first, with a note.
- **`room.php`**: the room and its weekly ratings together. A room Furni.info no longer holds
  (404) whose history is still served shows that history under "Gone", never a rebuilt record.

**Honesty rules** (`lib/social.php`, guarded by `tests/SocialWordingTest.php`):
- *Not collected* is never *none*: "Not collected: Furni.info has never collected this Habbo's
  rooms. That isn't “no rooms”." The test fails if a not-known answer's sentence starts with "No".
- *Hidden or empty*: Habbo answers a hidden friend list and an empty one the same, so neither is
  "no friends", and a missing friend count is never 0. A collected, empty count is a real 0.
- *Partial* lists (seen only from other Habbos' lists, or a group never walked in full) are "at
  least" and show no total.
- Dates are Furni.info's first sightings: never when a badge was earned, a friendship made or a
  group joined (Habbo publishes none of those). A member's "account from" is their account's age.
- A group's owner is "our guess", its counts are from the last complete walk with its date, and no
  count of members online is shown. A room never says who is in it.
- `describe_failure()` checks `PrivateProfileException` before `ForbiddenException`, which it
  extends: otherwise a private Habbo's list page would say the site isn't connected.

**Fixture mode** answers these from the SDK's own `Furni\Testing\UserFixtures` (invented Habbos,
all on NL); `habbo.php` lists the sample Habbos by id in preview mode:
- Habbos: fully collected, lists read but profile not (lower bounds, badges collected today),
  known only from other people's lists, hidden-or-empty friends with no badges and no rooms, and
  private;
- groups: walked in full (with the member-sort bound), members seen but never walked, never
  walked; rooms: with an undiscovered group, and lost with its ratings;
- another hotel, or a part of a sample that has no sample of its own, answers "unavailable",
  never someone else's data; an unknown id is a 404, as live.

## Hotels and who is online

- **`hotels.php`**: the nine hotels in one request (`hotels()->with(…)->list()`; the list embeds
  nothing by default, so every group shown is named). On a list a group has one state for all nine
  hotels: the page says "at least one hotel" is stale or "not every hotel" has a group, and each row
  shows when it was observed and what it lacks.
- **`hotel.php`**: the card and the online series together (two requests). `with()` embeds exactly
  the groups it names, so the card names all four: presence, population, activity, market.
- **Who is online is three numbers**: Habbos Furni.info follows seen online within the snapshot's
  window (a logout counts for that long), a statistical estimate of everyone, and visitors in open
  public rooms. None is "the number of players online"; together they bound it. A test fails if a
  page says "N players online".
- **The chart** (`presence_chart()`, server-rendered SVG, built with the dataviz method): one axis,
  2px lines, three colours validated for colour blindness against the site's panel. An hour with no
  samples breaks the line and is never drawn as 0; the running hour is shaded "still running"; a
  closed hour with fewer samples than its grain should have (schema 01) is marked under the axis.
  The series start comes from the answer's coverage. A legend, a table of every value, and a hover
  layer (`assets/presence-chart.js`: crosshair, one tooltip with every series, arrow keys). On a
  phone it scrolls sideways rather than shrinking its text.
- The card's other groups say what they count: tracked Habbos are the ones Furni.info holds, not
  registrations; activity counts tracked Habbos only; a collection lane's "newest data" is never a
  verdict on whether it works. Each number-level claim in `lib/hotel.php` cites its schema 01
  section or comes from the answer.

**Fixture mode** answers these from the SDK's `Furni\Testing\HotelFixtures`: NL fully collected
(with a full, an empty and a running hour), DE stale, FI added recently (no statistics yet), TR not
followed yet, and the nine-hotel list. Anything else, such as COM's card, is "unavailable".

## Histories and events

Every change Furni.info sees arrives as one event shape: what it is about, the counterpart, the
state before and after, and `timing`, which says how its time was established and the bounds it lies
between. `lib/events.php` turns that into one line, with rules `tests/EventWordingTest.php` checks
on every event the fixtures serve:

- **A removal never states a cause.** "No longer friends with", "no longer in group", "no longer owns
  room", "no longer owned by": Furni.info only saw that it was gone. The test rejects a list of cause
  words (sold, kicked, deleted, unfriended, …) in any removal.
- **A first sighting is never the date something happened.** It is "first seen between A and B", or
  "already there when Furni.info first looked" when there was no earlier look. Badges already held at
  that first look are one line, not a burst of events.
- **When is the bounds, by basis**: "changed between" two looks (confirmed), "gone by … (last seen
  …)" (a removal seen twice), "at about" (a poll). A missing lower bound is "by", never made up.
  "Became" is used only for a change seen between two looks; the test checks that too.
- A role not recorded at the time says so; a level-up that skipped levels says so; an outfit change
  lists what was put on and taken off; a type this site doesn't know yet is still a line.

The pages:
- **`habbo-history.php`**: the profile, then one page of the timeline (cost 2), by kind.
  `habbo.php` links to it rather than previewing it, so a profile stays at six requests.
- **`habbo-sessions.php`**: sessions over 7, 30 or 90 days, each end "about" its time within the
  session's own precision; "no end seen yet" for an open one, which over days is more likely a
  missed end.
- **`group.php`** shows who came and went; **`room.php`** its names and owners (a lost room keeps
  both under "Gone").
- **`activity.php`**: one page of the hotel's feed over public profiles. A profile turning private or
  public changes pages already served, so the feed has no `watch()` and the page doesn't poll.

**Fixture mode** answers these from the SDK's `Furni\Testing\EventFixtures` (which also answers
UserFixtures' routes): every S4 type, the first-look badge batch, unknown roles, an unknown type, not
collected and partial histories, open and closed sessions, NL's feed and DE's stale one.

## Search

- **`search.php`**: one family per tab (Habbos, groups, rooms), one request (cost 2), at most 25
  hits with no pages. `habbo.php` has a search box beside the exact-name lookup.
- **The order is the server's**, and the page keeps it: for Habbos, recently active first, then the
  closest names, so an idle exact match can sit below an active near-miss. A test checks that the
  page's order is the answer's. No score is shown: a similarity number invites more reading than it
  bears.
- **No match is never "doesn't exist"**: a search covers only the Habbos Furni.info holds and the
  groups and rooms it has discovered. The page says so, takes "searched N …" and the former-name
  coverage date from the answer, and for a Habbo offers the exact-name lookup, which can ask Habbo
  itself.
- The site checks the term's length against the contract (2–30 for Habbos, 2–60 for groups and rooms)
  before spending a request; the server's own refusal is still handled. There is no Habbo
  autocomplete: it would cost a request per keystroke and put real names in a dropdown.

**Fixture mode**: the SDK's `UserFixtures` search answers (an active near-miss above an idle exact
match, a former-name hit, group types, a room category, no match).

## The shop

Furni.info observes the in-game catalogue on Habbo.nl only, every six hours. `lib/shop.php` words it
by rules `tests/ShopWordingTest.php` checks on every ShopFixtures answer:

- **Never "now".** Every page says "as Furni.info last observed the shop, …; it is observed every 6
  hours", with both numbers from the answer's freshness. Limited stock is "N of M left when last
  observed", and a sell-out between two observations still shows the earlier count.
- **A price shows only what is published**: no points is never "0 diamonds"; points in a currency the
  API doesn't name (X11 `other`) are "points in a seasonal currency"; nothing to pay is "Free".
- **Page numbers belong to one edition of the shop.** Habbo renumbers them whenever it republishes
  (about every other day, schema 05). A page number that no longer answers is a 404 that says it was
  renumbered and links to the current tree, never "this page never existed". History shows its page
  names as text and never links them.
- **No page names is said, not hidden.** No catalogue index has been archived so far, so the tree is
  listed by number with each page's layout and offer count; nothing is named or nested on a guess.
- **A stretch in the shop ends at "last seen".** The catalogue says when something was missing, never
  why, so no removal date or cause is given; a price change starts a new stretch.
- **Other hotels are not covered**, said as such (never an outage), with a link to the same page on
  Habbo.nl; the site asks the API rather than assume, since coverage is the server's to widen.

The pages: `shop.php` (the tree), `shop-page.php` (a page and its offers), `shop-offers.php`
(filters: classname, currency, club level, limited, page), `shop-limited.php` (the share sold, a
whole percentage rounded down from the last counter), `shop-history.php` (linked from every
`item.php`). Each is one request.

**Fixture mode** answers from the SDK's `Furni\Testing\ShopFixtures` in the realistic, unindexed
case; the indexed and three-level trees, the seasonal currency and the stale state are covered by
the wording test.

## Badges, wear and leaderboards

These pages count things that are easy to mix up, so `lib/stats.php` keeps them apart by rules that
`tests/StatsWordingTest.php` checks on every BadgeFixtures and StatsFixtures answer:

- **Different counts are never merged.** A badge has Habbo's own count (with its own "checked" date;
  rechecked every 7 to 30 days, schema 07), the count among Habbos whose whole badge set Furni.info has
  collected, and a first sighting (never the release). A clothing item has "ever seen owning it" (each
  Habbo once, whatever set or colour) and "seen wearing it" (each Habbo's last observed outfit). Each
  is its own tile, and a count not fetched yet says "That isn't zero".
- **A share is of the Habbos Furni.info tracks**: "1 in 90", "of the 2,031,400 Habbos Furni.info
  tracks on Habbo.nl, not of every player", with the number from the answer's population.
- **A sample says so**: "20 of 1,834 public holders Furni.info has seen", in a random order that stays
  the same until the next refresh (the default: a sample in first-seen order favours the earliest
  collected). Pages that name Habbos are noindex.
- **A label says what it means.** The popularity label comes with where it sits ("above the 85% mark
  of the items being worn on Habbo.nl") and what the marks are, as the method document
  `clothing-popularity` (version 2026.11) defines them, with the method's name, version and link from
  the answer.
- **A leaderboard ranks a subset and says which**: "among the Habbos whose whole badge set Furni.info
  has collected on Habbo.nl, not every player there", rooms and groups among those discovered, each
  entry with the date its own number was observed (method document `leaderboards`, 2026.11).
- **Nothing found is not "nobody"**: "Furni.info hasn't seen a Habbo on Habbo.nl wearing it yet. That
  isn't 'nobody owns it'." A badge a hotel doesn't have says so, from the answer's availability.

The pages: `badges.php` (filters: name or code, rarity, kind; "Rarest first" by Habbo's count),
`badge.php` (two requests), `clothing.php` (three requests, linked from `item.php` for clothing),
`clothing-popular.php` and `leaderboards.php` (one request each, linked from `hotel.php`). Badge
pictures wait for S10: no badge art is shown. Badges and furni are different cases: this site hotlinks only Furni.info's own furni renders (see *Pictures and fonts*), never Habbo's or another host's pictures, and there is no render for badge art yet.

**Fixture mode** answers from the SDK's `Furni\Testing\BadgeFixtures` (without art, the realistic case)
and `Furni\Testing\StatsFixtures`, on every hotel.

## The market log and movers

`lib/marketlog.php` words the log by rules `tests/MarketLogWordingTest.php` checks on every
MarketFixtures event and StatsFixtures mover:

- **Every change is a window, never a moment**: "between 10:08 and 10:15 UTC on 17 Sep 2026", from
  the event's own timing ("by 04:00" when there was no earlier look). A price or offer-count change
  can show up to six hours late, a listing within a sweep or two (guide 12), and the page says so.
- **An offer that left the book "left the book".** It may have sold, expired or been withdrawn; the
  log can't tell which, so no sentence says "sold". The test bans the word.
- **The log settles and is corrected**: the last two minutes aren't shown yet, and the last three days
  may still change. What the log holds is quoted from the answer's coverage note, never typed in.
- **Each hotel's state is said**: a log running behind, half collected, or not kept for the hotel at
  all ("That doesn't mean nothing changed").
- **A mover's sales figure is Habbo's published daily one**, so there is none for 24 hours: that list
  doesn't send the minimum-sold filter and warns that a thinly traded item can top it.

The pages: `market-log.php` (filters: kind of change, classname, dates; one request), its opt-in
"Check for newer changes" (`market-log-delta.php` + `assets/market-log.js`: it starts from the newest
change shown minus the 120-second settling window, as the SDK's `watch()` does, and skips by id the
changes the log repeats), the latest 20 changes on `item-market.php`, and `movers.php` (7 days by
default; one request). All follow the hotel switcher.

**Fixture mode** answers from the SDK's `MarketFixtures` (the log on every hotel, each with its own
state) and `StatsFixtures` (the movers).

## The scrape guard

The hosted demo uses a server-side key to build pages and must not be a cheap way to read Furni.info in
bulk. Per-visitor limits, a per-request cap, a daily budget of real API calls, a short answer cache and a
route-by-route inventory are in [docs/SCRAPE-GUARD.md](docs/SCRAPE-GUARD.md). It is on in live mode, with
`config.local.php` → `'guard' => [...]` for the limits.

## Erasure

A Habbo can have their data erased, and a site that **stores** Furni.info data must delete theirs too: promptly, and at
the latest within 7 days. This site stores little, and shows how to honour it:

- **`bin/erasures-sync.php`**, run **daily** from cron (weekly is the bare minimum), calls `erasures()->sync()`. For each notice it
  records the Habbo as erased (an opaque id and the day) and deletes every cached answer and log line that names them. The
  callback is idempotent, the position is saved after each notice and survives an interrupted run, and a gap (a position older
  than the server keeps) clears every cached answer about people and resyncs.
- **The guard** (`Furni::client(erasedSubjects:)`) reads that list, so a cached copy of an erased Habbo is never served.
- **A 404 for a Habbo the site kept something about** is treated as an erasure too.
- **`erasure.php`** says all this to a visitor, with the last run's time and counts, and never an id.

Tests: `tests/ErasureTest.php` (an erased Habbo disappears from the cache and the logs, a re-delivered notice changes nothing,
the position persists, a stopped run resumes, a gap clears people).

## Pictures and fonts

The same as V1. Pictures come from Furni.info's renders (`render()` URLs built by the SDK), with a placeholder when one fails. The display font is Ubuntu Habbo if the
visitor has it installed, otherwise Chakra Petch (SIL OFL, licence included). Habbo artwork is ©
Sulake.
