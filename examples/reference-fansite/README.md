# Furni Club: the Furni.info SDK reference fansite

A small, locally runnable Habbo fansite built on the [Furni.info PHP SDK](../../README.md).
Visitors explore furniture, room bundles and crafting. Developers can open **How this page works**
at the bottom of each page to see the SDK calls behind it, and what they cost just now.

"Furni Club" is a working name. The site is plain PHP 8.2+ with ordinary templates, one
stylesheet and a few lines of JavaScript. There is no framework, no build step and no database.

## Run it

```bash
cd examples/reference-fansite
composer install
composer serve            # http://127.0.0.1:8080/  (or: php bin/serve.php --port=8181)
```

Without a `config.local.php`, the site starts in **fixture mode**. It uses a bundled *sample*
dataset, works offline, and says so in a banner on every page.

### How it gets the SDK

`composer.json` installs `furni/furni-php` from this repository through a Composer **path
repository** (`../..`, symlinked). The site therefore gets its own `vendor/` with the SDK and its
real dependencies (Guzzle, PSR interfaces), resolved for PHP 8.2 (`config.platform`). It never
loads the SDK repository's development autoloader. After changing the SDK, the site sees the change
at once, because the package is a symlink. The lock file is not committed: it would pin a
path-repository reference that changes with every SDK commit.

When the SDK is published, the only change is `composer require furni/furni-php` and removing the
`repositories` entry.

## Live mode

Copy `config.example.php` to `config.local.php` (git-ignored) and set `'mode' => 'live'`.

- **Credentials** (API key, and any perimeter headers such as a Cloudflare Access service token)
  come, in order, from:
  1. `api.key` / `api.headers` in `config.local.php`;
  2. the process environment (`FURNI_API_KEY`, `FURNI_API_BASE_URL`, `FURNI_API_HEADERS` as a JSON
     object);
  3. a dotenv file named by `api.env_file`.

  Inside the SDK repository, `'api' => ['env_file' => __DIR__.'/../../.env']` reuses the existing
  live-suite configuration without copying any secret. Credentials stay on the server. They are
  never sent to the browser, printed, logged or shown, and problems are reported without values.
- **TLS** is always verified. PHP on Windows ships without a CA bundle, and PHP reads its bundle
  only at start-up. Set `'ca_bundle' => 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt'`
  (or `FURNI_CA_BUNDLE`), and `bin/serve.php` passes it to the server as `-d curl.cainfo` and
  `-d openssl.cafile`.
- **A live failure is never replaced with sample data.** If Furni.info can't be reached, the page
  says so.
- **Cache and logs** go to `var/`, outside the document root (`public/`). The SDK's persistent
  file cache means a fresh answer is reused across page views and costs nothing.

`php bin/live-smoke.php` renders five pages in live mode with a hard budget of 10 SDK dispatches,
with retries disabled. It prints each page's requests and checks every page for credentials. On
Windows, pass the CA flags to PHP yourself: `php -d curl.cainfo=… -d openssl.cafile=… bin/live-smoke.php`.

## Pages

| Route | What it shows | SDK calls (cold cache) |
|---|---|---|
| `/` | Featured bundle, "spotted, not released yet", newest bundles | 3 together under `concurrently()`: `bundles()->find()`, `furni()->upcoming()->take(6)->list()`, `bundles()->…->page(limit: 6)`. Each section fails on its own. With no featured bundle configured, the newest in-shop bundle is looked up first (one more request, in sequence) |
| `/furni` | The hotel's catalogue: name filter, category, placement, kind, order, cursor pages | 2 together: `categories()->list()` and `filter()->sortBy()->page(limit: 24, cursor:)`. When a name filter finds nothing, a ranked `search()->take(8)` follows |
| `/furni/{classname}` | An item: facts, crafting (both ways), bundles, names on every hotel | 1 + 3: `with(Names, Recipes, Bundles)->allowPartial()->find()`. The relations are fetched only once the item exists |
| `/bundles`, `/bundles/{code}` | Bundles by release, price or name; contents piece by piece | 1 per page; the detail is 2 together (its "more bundles" list is the homepage's query, so it's often a cache hit) |
| `/crafting`, `/crafting/tables/{cn}`, `/crafting/recipes[/{output}]` | Tables, what each makes, recipes by ingredient, alternatives | 1 per page; a table is loaded completely (every page) or not at all |
| `/about` | Data sources, modes, picture credits | none |

The hotel is a query parameter (`?hotel=de`) that every link carries. Switching hotel keeps the
page and its filters but drops the pagination cursor, because a cursor belongs to one exact query.
A cursor the API rejects restarts from the first page with a note.

## Honest states

The site keeps apart the cases the SDK distinguishes:
- **Missing**: a 404 page, after one request.
- **Empty**: "not part of any bundle", "no recipes".
- **Not read yet**: an unread crafting table.
- **Unavailable**: an outage, shown as 503 with retry wording, never "doesn't exist".
- **Busy**: the rate limit or quota is used up.
- **Misconfigured**: shown to visitors without detail.
- **A lower bound**: "at least N credits (some unpriced)".

"In the shop" always means *in the last observed NL catalogue*. Dates are when Furni.info saw
something, not when Habbo published it.

## Pictures and fonts

- **Pictures** come from Furni.info's **experimental `/v0` renderer** (`api.furni.info/v0/render/…`).
  It's public, needs no key, and marks its responses `X-Api-Unstable`. The Furni.info team approved it as an
  interim source: this example does not use the SDK's render builders. The visitor's browser loads the
  images directly. They are not SDK requests and cost no quota. When a render fails, including the
  renderer's transparent 1×1 answer for unknown furni, a placeholder is shown. Set
  `'images' => 'off'` for placeholders only. The source is one class, `src/Imagery.php`.
- The homepage's room illustration (fixture mode) is a RoomSpec the Furni.info team composed. It's shown only
  next to the bundle whose furni it places, captioned as an illustration.
- **Display font:** "Ubuntu Habbo" if the visitor has it installed (`local()`; it's Sulake's and
  isn't redistributed here), otherwise **Chakra Petch** (SIL OFL 1.1, subset to Latin, in
  `public/assets/fonts` with its licence).
- Habbo and its furni artwork are © Sulake. The footer says so on every page.

## Fixture mode

`src/Fixtures/FixtureApi.php` is a small in-process stand-in for the endpoints above. The SDK
receives it as its transport (`Furni\Testing\MockTransport`), so every page runs the same SDK code
as in live mode. The data (`fixtures/dataset.json`) is invented for previews. Classnames are real,
so that pictures show; a few are deliberately unknown to the renderer, to show the placeholder.
Scenarios for checking error pages offline:
- `/furni/sample_outage`: 503;
- `/furni/sample_down`: no response;
- `/crafting/tables/sample_mystery_bench`: recipes not read yet.

## Tests and checks

```bash
composer test                      # PHPUnit: request construction, cursors, failure pages, config
```

The tests cover:
- what each page sends: hotel, filters, sort, limit and cursor;
- a cursor the API rejects;
- the ranked-search fallback;
- sections that fail independently;
- 404 vs 503 vs setup failures, and that a live failure never shows fixture data;
- that credentials never reach a page, debug output or a problem message;
- dotenv parsing and link building.

The code also passes the SDK repository's own PHPStan (level max) and PHP-CS-Fixer rules. They
scan `examples/`, and the templates are `.phtml`, which neither tool analyses.

## Layout

```text
public/            document root: index.php (front controller and php -S router), assets/
src/               Site (routing, errors, layout), Config, ClientFactory, Links, Imagery, Failure, Section, Explain
src/Pages/         one class per route: its SDK calls and its "How this page works"
src/Catalogue/     the catalogue's filters: request in, SDK query out
src/Fixtures/      fixture mode: the dataset loader and the in-process API
templates/         plain PHP templates (.phtml) and partials
fixtures/          sample data
bin/               serve.php, live-smoke.php
var/               cache and logs (git-ignored)
```
