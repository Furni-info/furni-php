# The scrape guard

The hosted demo builds its pages with a server-side key, and the key never reaches a browser. The
demo must not become a cheap way to read Furni.info in bulk either, so what a visitor can make it
ask is bounded **by the demo's own code**, in three layers that need nothing but a file (no service):

1. **What can be asked.** No route takes an API path, endpoint, sort, limit or page count from the
   visitor. Every parameter is a name or code clamped in length, a value from a fixed set (a hotel, a
   sort, a filter), or an opaque cursor the API itself issued. Lists show a fixed page size.
2. **How much a visitor may ask.** Per-IP token buckets (below), a cap on real API calls per request,
   and 429 with `Retry-After` when a bucket is empty.
3. **How much the demo may spend.** A budget of real API calls per UTC day for everyone together. When
   it is gone, pages that would need the API say "busy" (503, `Retry-After` to midnight) and **do not
   call it**, however many addresses ask. Pages and answers already cached still work.

"Real API call" means a request that leaves the process (it is reserved at the transport, before it is
sent). An answer from the SDK's file cache, or from the short answer cache below, costs nothing.

## The limits (defaults, `config.local.php` → `'guard' => [...]`)

| Limit | Default | Key |
|---|---|---|
| Page and JSON requests per visitor | burst 60, then 1 per second | `page_capacity`, `page_refill` |
| Real API calls per visitor | burst 40, then 30 per minute | `spend_capacity`, `spend_refill` |
| Requests that page deeper (carry `cursor` or `page`) | burst 20, then 2 per minute | `deep_capacity`, `deep_refill` |
| Requests that store or delete (saved rooms) | burst 3, then 1 per 10 minutes | `write_capacity`, `write_refill` |
| Real API calls for the whole demo per UTC day | 4000 | `daily_budget` |
| Real API calls one request may make | 20 (the heaviest page makes about 5) | `request_cap` |

With `'profile' => 'production'` (config.example.php) the defaults become 40 page requests then 1 every 2 s, 25 real calls then 15 a minute, 10 deep then 1 a minute, a request cap of 12 and **3000 a day** for the whole site (`SITE_PRODUCTION_GUARD`); the profile also refuses `render_proxy`, the request log and any switch that turns the guard off. Keys you set under `guard` still win.

The guard is **on in live mode**, and off in preview (fixture) mode unless `'guard' => ['enabled' => true]`.
Its state is one JSON file, `var/guard/state.json` (git-ignored), holding token counts keyed by a salted
hash of the visitor's address: the address itself is never stored or logged. Behind a reverse proxy,
`'proxy_header' => 'X-Forwarded-For'` (or the proxy's own header) makes the visitor that header's first
address; name it only if your proxy sets it and strips it from outside requests, or visitors can
pick their own bucket. The daily budget is shared, so spoofing a header doesn't escape it.

## Known limits

- **One lock.** The guard's state is one JSON file under an exclusive lock, so under a flood from many
  addresses every request waits its turn at it (rows are pruned once past 5000). That is fine for a demo,
  and the daily budget still bounds what the API is asked whatever the flood does. A busier deployment
  would put the buckets in APCu or Redis behind the same `Guard` class.
- **The address is the visitor.** Without `proxy_header`, everyone behind one proxy shares one bucket;
  with it, the header must be one the proxy sets and strips from outside requests.
- **Not a login.** A visitor who changes address gets fresh per-visitor buckets. The daily budget and
  the cache are what bound the key across addresses.

## Short answer cache

The live-update routes (`market-delta.php`, `market-log-delta.php`) answer the same watermark and rows for
5 seconds from `var/guard/answer-*.json`, and `suggest.php` the same prefix for 30 seconds, keyed on the
validated parameters. A script repeating a request spends the key once. Apart from that, the SDK's
file cache (`var/cache`) serves repeat page views from the API's own freshness rules.

A live-update poll whose watermark is older than an hour (a tab left open overnight) is refused as
`bad-watermark` instead of walking the whole backlog; the page reloads.

## Route inventory

"Calls" is the worst case of real API calls for one request on the preview sample, with a cold cache
(measured, not guessed). "Free-form" is the visitor's text, clamped to the length in brackets (the
default is 80); everything else is from a fixed set or an issued cursor. What a script can enumerate
is bounded by the buckets above whatever the route.

| Route | Key used | Parameters | Free-form | A script could enumerate | Calls |
|---|---|---|---|---|---|
| `index.php`, `hotels.php`, `hotel.php`, `activity.php` | yes | `hotel`, `range`, `window`, `show`, `cursor` | none | hotel counts, a feed page | 1–3 |
| `furni.php`, `search.php` | yes | `q`, `category`, `type`, `rare`, `expired`, `sort`, `former`, `in`, `cursor` | `q` (80) | the catalogue by paging (deep bucket) | 2 |
| `item.php`, `item-market.php`, `table.php`, `recipe.php`, `recipes.php`, `crafting.php`, `bundle.php`, `bundles.php` | yes | `cn`, `code`, `output`, `ingredient`, `history`, `cursor`, `sort`, `shop`, `expired` | `cn`, `code` (100) | items by classname | 1–7 |
| `market.php`, `market-log.php`, `movers.php`, `deals.php`, `trending.php`, `volume.php`, `market-stats.php`, `ltd.php`, `book.php`, `live-market.php` | yes | `sort`, `kind`, `from`, `to`, `window`, `direction`, `min_*`, `category`, `by`, `live`, `cursor` | `cn` | market lists by paging | 1 |
| `shop*.php` (`shop`, `shop-page`, `shop-offers`, `shop-history`, `shop-limited`) | yes | `id`, `cn`, `club`, `currency`, `limited`, `order`, `page`, `cursor`, `sort` | `cn` | offers by paging | 1 |
| `clothing.php`, `clothing-popular.php`, `leaderboards.php` | yes | `cn`, `wearers`, `part`, `metric`, `board`, `cursor` | `cn` | popularity lists by paging | 1–3 |
| `badges.php`, `badge.php` | yes | `code`, `q`, `rarity`, `achievement`, `owners`, `sort`, `cursor` | `code`, `q` | badges, a holder **sample** (20) | 1–2 |
| `habbo.php`, `habbo-*.php` (friends, badges, groups, rooms, history, sessions) | yes | `id`, `name`, `hotel`, list filters and `cursor` | `name`, `id` (100) | public profiles by name or id (a lookup, never a list) | 1–6 |
| `group.php`, `room.php` | yes | `id`, `badge`, `numeric`, filters, `cursor` | `id`, `badge` | a group or room by id | 3–4 |
| `suggest.php` (JSON) | yes | `q`, `hotel` | `q` (60) | furni names, **8** per answer: only name, classname, category, url, image | 1 |
| `market-delta.php`, `market-log-delta.php` (JSON) | yes | `since`, `cn`, `kind`, `hotel` | `since` (a timestamp), `cn` (50 names) | rows the page shows, since a watermark ≤ 1 h old | 1–3 |
| `studio.php`, `studio-avatar.php`, `studio-furni.php` | none | build addresses only | `figure`, `cn` | nothing: pages make no call | 0 |
| `studio-room.php` | none (saved rooms: yes, if enabled) | the room form; saved rooms list | spec fields (clamped) | saved rooms (≤ 8) | 0–1 |
| `studio-room-image.php` | posts a spec to the render route (stores nothing, costs nothing) | the room form | spec fields, `scale` (1 or 2, else 400) | an image | 1 |
| `studio-room-furni.php` | 2 calls for one classname (its facts, its visual), both cached | the room editor | `cn` (the studio's classname check, a refusal costs no call) | a fixed JSON of named fields (footprint, directions, states, a still per direction): not a pass-through | 2 |
| `studio-room-save.php`, `studio-room-delete.php` | **yes, writes** | POST: spec, id, CSRF token | spec, id | stores at most 8 rooms | 1–3 |
| `render-proxy.php` | no key | path under `/render/…` or `/badges/…/image`; options from a fixed list | none | images; kept on disk for a day (`var/render-cache`, 200 MB) | 0 (its own bucket: a burst of 300, then 20 a second per visitor; the API bucket is never drawn on) |
| `embed.php`, `embed-api.php` | publishable key only, fixture only | `cn`, `key` | `cn` | nothing live | 0 |
| `render-sample.php` | none (preview mode only) | image options | none | sample images | 0 |
| `about.php`, `erasure.php` | none | none | none | none | 0 |

JSON routes return only what their page's UI needs (named fields, never a raw API body). The image
proxy returns image bytes only, never JSON, and only for addresses under `/render/…` and
`/badges/<code>/image` with options from a fixed list: any other option never reaches the API.

## Saved rooms (the one place the demo writes)

`studio-room-save.php` (POST, a stored room costs the app quota) and `studio-room-delete.php`
are **off unless the operator sets `FURNI_STUDIO_SAVE=1`** (they answer 404 otherwise), need a
same-origin request with a CSRF token, are capped at 8 stored rooms for the whole demo, and have their own
bucket (burst 3, then one per ten minutes) on top of the others. The hosted configuration leaves them off.

## robots.txt

`public/robots.txt` disallows the dynamic routes. It is a courtesy, not a control: everything above applies
to a client that ignores it.
