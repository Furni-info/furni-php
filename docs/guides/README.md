# Furni.info PHP SDK guides

Guides for building a fansite or tool on [Furni.info](https://furni.info) with the official PHP SDK.
They are written in order: each builds on the one before. The first five cover everything most
sites need. Ordinary, sequential PHP comes first; optimization and concurrency come last,
because you rarely need them.

| # | Guide | You will learn |
|---|---|---|
| 1 | [Getting started](01-getting-started.md) | install, create one client, make your first calls |
| 2 | [Hotels and the resource families](02-hotels-and-resources.md) | hotel context, and what each family offers |
| 3 | [Search, exact lookups and enrichment](03-search-lookups-enrichment.md) | `search()`, `get()`/`find()`, `with()` |
| 4 | [Pagination and streaming](04-pagination-and-streaming.md) | `page()`, `take(n)->list()`, `stream()` |
| 5 | [Errors and missing data](05-errors-and-missing-data.md) | missing, empty, unavailable, incomplete |
| 6 | [Caching and revalidation](06-caching.md) | what is cached, ETags, persistent stores |
| 7 | [Quota, profiles and retries](07-quota-profiles-retries.md) | cost, rate limits, how long the SDK waits |
| 8 | [Testing your application](08-testing-with-mocktransport.md) | `MockTransport`, fake clocks, no network |
| 9 | [Diagnostics and logging](09-diagnostics-and-logging.md) | what a call did, events, PSR-3 logs, the repeated-request warning |
| 10 | [Optimization and concurrency](10-optimization-and-concurrency.md) | making fewer requests, and waiting less |
| 11 | [Laravel](11-laravel.md) | configuration, container, cache, logging, jobs |
| 12 | [The live market](12-market.md) | price heads by state, the offer book, deltas with `watch()`, snapshots |
| 13 | [Users, groups, rooms and achievements](13-users.md) | profiles and their collected groups, private profiles, what an empty list means |
| 14 | [Hotels and presence](14-hotels-and-presence.md) | one hotel's card, online now and what it means, the presence series and its gaps |
| 15 | [Histories and events](15-histories-and-events.md) | timelines and histories, wording events honestly, catching up with `watch()`, the activity ticker |
| 16 | [The shop](16-shop.md) | NL's catalogue: pages that renumber, a missing page index, honest prices and limited counters, an item's shop history |
| 17 | [Badges, wear and leaderboards](17-badges-wear-leaderboards.md) | badges and their three counts, owner and wearer samples, what owner counts mean, leaderboards that rank a subset |
| 18 | [Render images and composed rooms](18-render.md) | canonical render URLs with no key, fetching bytes and `X-Render-*` headers, composed rooms and their limits |
| 19 | [Setting up a fansite](19-fansite-setup.md) | a persistent cache, what the burst and daily limits mean for a page that makes N calls, a clean busy page |

Every model's fields, types and reading methods are in the generated
[model and field reference](../reference/MODELS.md).

## Which code runs in CI

- **Executed examples.** Files in `examples/guides/` run in the SDK's test suite
  (`tests/DX/GuideExamplesTest.php`) against recorded responses. The tests check both their output
  and how many requests they make. The testing guide's code is itself a test
  (`tests/DX/TestingGuideTest.php`). The Laravel recipe files in `examples/laravel/` are installed
  into a fresh Laravel application by `tools/verify-laravel-recipe.sh`.
- **Snippets.** Short code blocks inside a guide use the real, current API but are not executed on
  their own. Where a snippet comes from an executed file, the guide names the file.

## Conventions

- Snippets leave out most `use` lines. The [method reference](../reference/METHODS.md) ends with the
  namespace of every public class (`FurniSort` is `Furni\FurniSort`, `PriceState` is
  `Furni\Enums\PriceState`).
- A feature added after `1.0.0-beta.1` says **Since 1.0.0-beta.2** or **Since 1.0.0-beta.3** (or the release that added it); a
  guide section on one says so too. Installed code older than that does not have it.
- `$client` is a `Furni\Client` created once, as in guide 1.
- Results are always the SDK's typed objects. Unknown values are `null`, never `0` or `''`.
- "Observed" means observed by Furni.info. When Furni.info saw the data (`meta()->freshness`) is a
  different question from when your application fetched it (`response()->cache()`).
- Costs and limits named here are examples. They are server policy, and they are reported by
  every response (`X-RateLimit-Cost`), so read them from there rather than from a guide.

The reference for every class and method is in the source docblocks, and `docs/reference/MODELS.md`
lists every model and field.
