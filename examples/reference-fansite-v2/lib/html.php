<?php

declare(strict_types=1);

/*
 * The shared HTML: page header and footer, cards, the pager, state boxes, error pages and the
 * "How this page works" panel. Everything from the API is text, so it goes through e().
 */

use Furni\Data\Furni\Ingredient;
use Furni\Data\Furni\RecipeValuation;
use Furni\Execution\ExecutionReport;
use Furni\Meta\Ref;
use Furni\Results\Bundles\BundleEntry;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\Furni\FurniMatch;
use Furni\Results\Page;

function e(string|int|float|null $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** A category or line code as a label: `wall_decoration` → "Wall decoration". */
function label(?string $code): string
{
    return $code === null || $code === '' ? '—' : e(ucfirst(str_replace('_', ' ', $code)));
}

function plural(int $n, string $one, string $many): string
{
    return number_format($n).' '.($n === 1 ? $one : $many);
}

function day(?DateTimeInterface $at, string $unknown = 'unknown'): string
{
    return $at === null ? $unknown : e($at->format('j M Y'));
}

/** The name to show for a reference: its name, or its id when the name is null or blank (live data has both). */
function ref_name(Ref $ref): string
{
    return $ref->name !== null && trim($ref->name) !== '' ? $ref->name : $ref->id;
}

// ---- page frame -------------------------------------------------------------------------------

/**
 * @param string $nav     the active menu entry: discover, furni, market, hotel, shop, habbos, bundles or crafting
 * @param bool   $noindex keep the page out of search engines (pages about a Habbo, a group or a room)
 */
function page_start(string $title, string $nav = '', bool $noindex = false): void
{
    $hotel = current_hotel();
    $menu = ['discover' => ['/', 'Discover'], 'furni' => ['/furni.php', 'Catalogue'], 'market' => ['/market.php', 'Market'], 'hotel' => ['/hotels.php', 'Hotels'], 'shop' => ['/shop.php', 'Shop'], 'badges' => ['/badges.php', 'Badges'], 'habbos' => ['/habbo.php', 'Habbos'], 'bundles' => ['/bundles.php', 'Bundles'], 'crafting' => ['/crafting.php', 'Crafting'], 'studio' => ['/studio.php', 'Studio']];
    // The hotel form resubmits the current page with its filters, minus the cursor: a cursor
    // belongs to one exact query, and the hotel is part of it.
    $keep = array_diff_key(array_filter($_GET, 'is_string'), ['hotel' => true, 'cursor' => true]);
    $path = parse_url(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
    $devTiming = site_config()['dev_timing'];
    $umamiId = site_config()['umami_website_id'];
    if ($noindex && ! headers_sent()) {
        header('X-Robots-Tag: noindex, nofollow');
    }
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Furni Club</title>
<meta name="color-scheme" content="dark">
<?php if ($noindex): ?><meta name="robots" content="noindex, nofollow"><?php endif ?>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/site.css">
<script src="/assets/site.js" defer></script>
<script src="/assets/furni-stage.js" defer></script>
<script src="/assets/studio-copy.js" defer></script>
<script src="/assets/room-editor.js" defer></script>
<script src="/assets/autocomplete.js" defer></script>
<script src="/assets/market-live.js" defer></script>
<script src="/assets/presence-chart.js" defer></script>
<?php if ($umamiId !== null): ?><script defer src="/umami/script.js" data-website-id="<?= e($umamiId) ?>" data-host-url="/umami" data-exclude-search="true" data-do-not-track="true"></script>
<?php endif ?>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<?php if (is_fixture_mode()): ?>
<div class="mode" role="note"><strong>Preview mode</strong> — you’re browsing <em>sample data</em>, not live Furni.info data. <a href="<?= e(url('/about.php')) ?>">What does that mean?</a></div>
<?php endif ?>
<header class="top">
  <div class="top__in">
    <a class="brand" href="<?= e(url('/')) ?>" aria-label="Furni Club, home">
      <span class="brand__mark" aria-hidden="true"></span>
      <span class="brand__name">furni<b>club</b></span>
      <small class="brand__tag">a Furni.info fansite</small>
    </a>
    <nav class="nav" aria-label="Main">
      <?php foreach ($menu as $key => [$href, $text]): ?>
        <a href="<?= e(url($href)) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= e($text) ?></a>
      <?php endforeach ?>
    </nav>
    <form class="hotel" method="get" action="<?= e(is_string($path) ? $path : '/') ?>">
      <?php foreach ($keep as $name => $value): ?>
        <input type="hidden" name="<?= e((string) $name) ?>" value="<?= e($value) ?>">
      <?php endforeach ?>
      <label class="hotel__label" for="hotel-select">Hotel</label>
      <select id="hotel-select" name="hotel">
        <?php foreach (Furni\Hotel::known() as $option): ?>
          <option value="<?= e($option->value) ?>"<?= $option === $hotel ? ' selected' : '' ?>><?= e(hotel_name($option)) ?></option>
        <?php endforeach ?>
      </select>
      <button type="submit" class="hotel__go">Switch</button>
    </form>
  </div>
  <?php if ($nav !== 'discover'): ?>
  <form class="search" method="get" action="/furni.php" role="search" data-autocomplete data-endpoint="/suggest.php"<?= $devTiming ? ' data-dev-timing' : '' ?>>
    <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>" data-hotel>
    <label class="search__label" for="site-search">Find furni</label>
    <div class="search__box">
      <input id="site-search" name="q" type="search" value="<?= e($nav === 'furni' ? input('q', 60) : null) ?>" maxlength="60"
             placeholder="Throne, dragon, bazaar…" autocomplete="off" spellcheck="false"
             role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="site-search-list" aria-describedby="site-search-status">
      <ul id="site-search-list" class="search__list" role="listbox" aria-label="Suggestions" hidden></ul>
    </div>
    <button type="submit" class="button button--primary">Search</button>
    <p id="site-search-status" class="search__status" aria-live="polite"></p>
  </form>
  <?php endif ?>
</header>
<main id="main" class="main" tabindex="-1">
<?php
}

function page_end(): void
{
    ?>
</main>
<footer class="foot">
  <div class="foot__in">
    <p><strong class="foot__brand">furni club</strong> — a small fansite with curious intentions, and the reference example for the <a href="https://furni.info">Furni.info</a> PHP SDK.</p>
    <p class="foot__fine">
      <?= is_fixture_mode() ? 'Sample data (preview mode).' : 'Data: Furni.info, as last observed.' ?>
      <?= e(pictures_note()) ?>
      Habbo and its furni artwork are © Sulake. This site isn’t affiliated with or endorsed by Sulake.
      <a href="<?= e(url('/about.php')) ?>">About this site</a> · <a href="<?= e(url('/erasure.php')) ?>">Erasure</a>
    </p>
  </div>
</footer>
</body>
</html>
<?php
}

/**
 * "How this page works": the page's own SDK code (the lines between the two
 * `// [how-this-page-works]` markers in the page file, so it can never drift from what runs), a
 * few notes, and what the calls just cost according to the SDK's execution() report.
 *
 * @param list<string>                   $notes
 * @param array<string, ExecutionReport> $reports label => report
 */
function how_this_page_works(string $pageFile, array $notes, array $reports): void
{
    $source = (string) file_get_contents($pageFile);
    $code = preg_match('~// \[how-this-page-works\]\R(.*?)\R[ \t]*// \[/how-this-page-works\]~s', $source, $m) ? $m[1] : '';
    // Remove the common indentation.
    $lines = explode("\n", str_replace("\r", '', $code));
    $indent = min(array_map(static fn(string $l): int => strlen($l) - strlen(ltrim($l)), array_filter($lines, static fn(string $l): bool => trim($l) !== '')) ?: [0]);
    $code = implode("\n", array_map(static fn(string $l): string => (string) substr($l, $indent), $lines));
    ?>
<details class="how">
  <summary><span class="how__icon" aria-hidden="true">{ }</span> How this page works</summary>
  <div class="how__body">
    <ul class="how__notes">
      <?php foreach ($notes as $note): ?><li><?= e($note) ?></li><?php endforeach ?>
    </ul>
    <p class="how__label">The code that ran, from <code><?= e('public/'.basename($pageFile)) ?></code>:</p>
    <pre class="how__code"><code><?= e($code) ?></code></pre>
    <?php foreach ($reports as $label => $r): ?>
      <p class="how__run">
        <span class="how__label">Just now · <?= e($label) ?></span>
        <span><?= plural($r->requests, 'request', 'requests') ?></span>
        <span><?= e($r->network) ?> sent<?= is_fixture_mode() ? ' to the sample API' : '' ?></span>
        <span><?= e($r->cacheHits) ?> from cache</span>
        <span>cost <?= e($r->cost) ?></span>
        <span><?= e(number_format($r->durationMs)) ?> ms</span>
      </p>
    <?php endforeach ?>
  </div>
</details>
<?php
}

// ---- small building blocks --------------------------------------------------------------------

/** A picture in a frame. Without a source, or when it fails to load, the frame shows a placeholder. */
function art(?string $src, string $alt, string $size = 'card', string $glyph = '', ?string $srcset = null): string
{
    $glyph = e(mb_strtoupper(mb_substr($glyph !== '' ? $glyph : $alt, 0, 1)));
    if ($src === null) {
        return '<span class="art art--'.e($size).' art--empty" data-glyph="'.$glyph.'" aria-hidden="true"></span>';
    }

    return '<span class="art art--'.e($size).'" data-glyph="'.$glyph.'"><img src="'.e($src).'"'.($srcset !== null ? ' srcset="'.e($srcset).'"' : '').' alt="'.e($alt).'" loading="lazy" decoding="async" data-fallback></span>';
}

/** A catalogue entry or search match as a card. Uses only the entry's own fields: no extra requests. */
function furni_card(FurniEntry|FurniMatch $furni, ?string $note = null): void
{
    $caps = $furni->summary->capabilities;
    $year = $furni->summary->releaseYear;
    $name = $furni->name !== null && $furni->name !== '' ? $furni->name : $furni->classname;
    ?>
<li class="card">
  <a class="card__link" href="<?= e(url('/item.php', ['cn' => $furni->classname])) ?>">
    <?= art(furni_image($furni->classname), '', 'card', $name, furni_srcset($furni->classname)) ?>
    <span class="card__name"><?= e($name) ?></span>
    <span class="card__meta"><?= label($furni->category) ?><?= $year !== null ? ' · '.e($year) : '' ?></span>
    <?php if ($note !== null): ?><span class="card__meta"><?= e($note) ?></span><?php endif ?>
    <span class="badges">
      <?php if ($caps->rare): ?><span class="badge badge--rare">Rare</span><?php endif ?>
      <?php if ($caps->ltd): ?><span class="badge badge--ltd">LTD</span><?php endif ?>
      <?php if ($furni->nameHotel !== null && $furni->nameHotel !== current_hotel()): ?><span class="badge badge--soft" title="No name in this hotel’s language yet">name: <?= e(strtoupper($furni->nameHotel->value)) ?></span><?php endif ?>
    </span>
  </a>
</li>
<?php
}

function bundle_card(BundleEntry $bundle): void
{
    $s = $bundle->summary;
    $price = $s->price === null ? 'Never priced' : number_format($s->price->credits).' credits'.($s->price->diamonds > 0 ? ' + '.number_format($s->price->diamonds).' diamonds' : '');
    ?>
<li class="bcard">
  <a class="bcard__link" href="<?= e(url('/bundle.php', ['code' => $s->code])) ?>">
    <span class="bcard__box" aria-hidden="true"><span><?= e($s->furniCount) ?></span></span>
    <span class="bcard__body">
      <span class="bcard__name"><?= e($s->name) ?></span>
      <span class="bcard__meta"><?= plural($s->furniCount, 'different furni', 'different furni') ?><?= $s->exclusiveCount > 0 ? ' · '.e($s->exclusiveCount).' bundle-only' : '' ?></span>
      <span class="bcard__meta"><?= e($price) ?><?= $s->latestReleaseSeenAt !== null ? ' · last seen '.day($s->latestReleaseSeenAt) : '' ?></span>
      <?php if ($s->inShop): ?><span class="badges"><span class="badge badge--shop" title="Present in the last observed NL catalogue">In the shop (last seen)</span></span><?php endif ?>
    </span>
  </a>
</li>
<?php
}

/**
 * One recipe. The SDK has three recipe shapes (a catalogue entry, a recipe detail and an item's
 * crafting context), so this takes their shared fields.
 *
 * @param list<Ingredient> $ingredients
 */
function recipe_card(Ref $output, int $quantity, Ref $table, array $ingredients, ?RecipeValuation $valuation, bool $showOutput = true, bool $showTable = true): void
{
    ?>
<article class="recipe">
  <?php if ($showOutput): ?>
    <a class="recipe__output" href="<?= e(url('/recipe.php', ['output' => $output->id])) ?>">
      <?= art(furni_image($output->id), '', 'thumb', ref_name($output), furni_srcset($output->id)) ?>
      <span><b><?= e(ref_name($output)) ?></b><?= $quantity > 1 ? ' <span class="qty">×'.e($quantity).'</span>' : '' ?></span>
    </a>
  <?php endif ?>
  <?php if ($showTable): ?>
    <p class="recipe__at">Crafted at <a href="<?= e(url('/table.php', ['cn' => $table->id])) ?>"><?= e(ref_name($table)) ?></a><?= ! $showOutput && $quantity > 1 ? ', makes '.e($quantity) : '' ?></p>
  <?php endif ?>
  <ul class="recipe__ingredients" aria-label="Ingredients">
    <?php foreach ($ingredients as $ingredient): ?>
      <li><a href="<?= e(url('/item.php', ['cn' => $ingredient->furni->id])) ?>">
        <?= art(furni_image($ingredient->furni->id), '', 'chip', ref_name($ingredient->furni), furni_srcset($ingredient->furni->id)) ?>
        <span><span class="qty"><?= e($ingredient->quantity) ?>×</span> <?= e(ref_name($ingredient->furni)) ?></span>
      </a></li>
    <?php endforeach ?>
  </ul>
  <?php if ($valuation !== null): ?>
    <p class="recipe__value">
      <?php if ($valuation->ingredientCost === null): ?>
        Ingredient cost on <?= e(hotel_name($valuation->hotel)) ?>: unknown (no prices yet).
      <?php else: ?>
        Ingredients on <?= e(hotel_name($valuation->hotel)) ?>: <?= $valuation->complete ? '' : 'at least ' ?><b><?= e(number_format($valuation->ingredientCost)) ?></b> credits<?= $valuation->complete ? '' : ' (some unpriced)' ?>.
      <?php endif ?>
    </p>
  <?php endif ?>
</article>
<?php
}

/**
 * "Next" continues the same query with the page's cursor; "First page" starts it over. There is
 * no "Previous": cursors only point forward.
 *
 * @param Page<mixed>           $page
 * @param array<string, string> $query the current filters, without the cursor
 */
function pager(Page $page, string $path, array $query, bool $isFirstPage): void
{
    if ($isFirstPage && ! $page->hasMore) {
        return;
    }
    ?>
<nav class="pager" aria-label="Pages">
  <?php if (! $isFirstPage): ?><a class="button button--ghost" href="<?= e(url($path, $query)) ?>">← First page</a><?php endif ?>
  <?php if ($page->hasMore): ?><a class="button" rel="next" href="<?= e(url($path, $query + ['cursor' => $page->nextCursor])) ?>">Next page →</a><?php endif ?>
</nav>
<?php
}

/**
 * A section that could not load, said honestly instead of an empty box.
 *
 * @param array{kind: string, title: string, message: string} $failure from describe_failure()
 */
function problem_box(array $failure): void
{
    echo '<div class="state state--'.e($failure['kind']).'" role="status"><strong>'.e($failure['title']).'</strong><span>'.e($failure['message']).'</span></div>';
}

/**
 * The box for a relation that allowPartial() let fail: "unavailable", "busy", ... never "none".
 *
 * @param Furni\Results\Relation<object> $relation
 */
function relation_problem(Furni\Results\Relation $relation): void
{
    problem_box(describe_failure($relation->failure()->exception ?? Furni\Exceptions\FurniException::class));
}

// ---- whole-page answers -----------------------------------------------------------------------

/** A 404 page; stops the script. */
function not_found(string $title, string $message): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(404);
    page_start($title);
    ?>
<section class="oops oops--missing">
  <p class="eyebrow">Not found</p>
  <h1><?= e($title) ?></h1>
  <p class="lede"><?= e($message) ?></p>
  <p class="oops__links"><a class="button" href="<?= e(url('/furni.php')) ?>">Search the catalogue</a> <a class="button button--ghost" href="<?= e(url('/')) ?>">Back to discoveries</a></p>
</section>
<?php
    page_end();
    exit;
}

/** The page for an uncaught exception (see bootstrap.php). Never shows the exception's details. */
function error_page(Throwable $e): void
{
    $failure = describe_failure($e);
    if (! headers_sent()) {
        http_response_code($failure['status']);
        if ($e instanceof Furni\Exceptions\RateLimitExceededException || $e instanceof Furni\Exceptions\TemporarilyUnavailableException) {
            $retry = $e->retryAfter();
            if ($retry !== null) {
                header('Retry-After: '.$retry);
            }
        }
    }
    $eyebrow = match ($failure['kind']) {
        'missing' => 'Not found',
        'unreadable' => 'Unreadable answer',
        default => 'Temporarily unavailable',
    };
    page_start($failure['title']);
    ?>
<section class="oops oops--<?= e($failure['kind']) ?>">
  <p class="eyebrow"><?= e($eyebrow) ?></p>
  <h1><?= e($failure['title']) ?></h1>
  <p class="lede"><?= e($failure['message']) ?></p>
  <p><a class="button" href="<?= e(url('/')) ?>">Back to discoveries</a></p>
</section>
<?php
    page_end();
}

/**
 * A select field for a filter form.
 *
 * @param array<int|string, string> $options value => label
 */
function form_select(string $id, string $name, string $label, string $current, array $options, string $hint = ''): string
{
    $html = '<div class="field"><label for="'.e($id).'">'.e($label).'</label><select id="'.e($id).'" name="'.e($name).'">';
    foreach ($options as $value => $text) {
        $html .= '<option value="'.e((string) $value).'"'.((string) $value === $current ? ' selected' : '').'>'.e($text).'</option>';
    }

    return $html.'</select>'.($hint !== '' ? '<small>'.e($hint).'</small>' : '').'</div>';
}

/** A text or number input. */
function form_input(string $id, string $name, string $label, string $current, string $placeholder = '', string $hint = '', string $type = 'text', bool $grow = false, string $list = ''): string
{
    return '<div class="field'.($grow ? ' field--grow' : '').'"><label for="'.e($id).'">'.e($label).'</label><input id="'.e($id).'" name="'.e($name).'" type="'.e($type).'" value="'.e($current).'" placeholder="'.e($placeholder).'" maxlength="200" autocomplete="off"'.($list !== '' ? ' list="'.e($list).'"' : '').'>'.($hint !== '' ? '<small>'.e($hint).'</small>' : '').'</div>';
}
