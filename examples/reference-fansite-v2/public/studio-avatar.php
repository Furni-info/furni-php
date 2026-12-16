<?php

declare(strict_types=1);

use Furni\Render\Render;

/*
 * The avatar studio: /studio-avatar.php?figure=…&gesture=sml&dir=2
 *
 * Every option is a query parameter, so the address of this page describes the picture. The picture
 * is the URL the SDK's render()->avatar() builds.
 */

require __DIR__.'/../bootstrap.php';

/** @var array<string, mixed> $in */
$in = array_filter($_GET, static fn(mixed $v): bool => is_string($v));

// A chip or a wheel button sends `pick=field:value`: apply it and land on an address that holds only the state.
if (isset($in['pick'])) {
    $next = studio_avatar_pick($in);
    header('Location: /studio-avatar.php'.($next !== [] ? '?'.http_build_query($next, '', '&', PHP_QUERY_RFC3986) : ''), true, 303);
    exit;
}

$figure = studio_opt($in, 'figure', 200) ?? STUDIO_FIGURE;
$base = site_config()['render_base'];

// [how-this-page-works]
$studio = studio_avatar($in, $base);
$strip = studio_avatar_strip($in, $base, '/studio-avatar.php');
// [/how-this-page-works]

$get = static fn(string $name): string => is_string($in[$name] ?? null) ? $in[$name] : '';
page_start('Avatar studio', 'studio', noindex: true);
$needs = studio_needs_render();
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/studio.php')) ?>">Studio</a> / <span>Avatar</span></nav>

<header class="page-head">
  <p class="eyebrow">Render studio</p>
  <h1>Avatar</h1>
  <p class="lede">Pick a look, turn it, give it something to do. The picture, its address and the SDK code that builds it change together.</p>
</header>

<?php if ($needs !== null): ?><p class="avail avail--not-covered" role="status"><?= e($needs) ?></p><?php endif ?>

<form class="avatar-studio" method="get" action="/studio-avatar.php">
  <button class="sr-only" type="submit" tabindex="-1">Draw</button>
  <?php foreach (['dir', 'head', 'gesture', 'headonly'] as $kept): ?>
    <?php if ($get($kept) !== ''): ?><input type="hidden" name="<?= e($kept) ?>" value="<?= e($get($kept)) ?>"><?php endif ?>
  <?php endforeach ?>

  <fieldset class="chipset"><legend>Look</legend>
    <div class="presets">
      <?php foreach (STUDIO_FIGURES as $key => [$label, $look]): ?>
        <button class="preset" type="submit" name="pick" value="preset:<?= e($key) ?>" aria-pressed="<?= $figure === $look ? 'true' : 'false' ?>">
          <img src="<?= e(Render::at($base)->avatar($look)->headOnly()->direction(2)->url()) ?>" alt="" width="44" height="44" loading="lazy" decoding="async" data-fallback>
          <span><?= e($label) ?></span>
        </button>
      <?php endforeach ?>
    </div>
  </fieldset>

  <div class="avatar-studio__main">
    <section class="avatar-studio__stage" aria-labelledby="result">
      <h2 class="section-title" id="result"><span>Result</span> The picture and its address</h2>
      <?= studio_picture($studio, 'An avatar drawn from the look and options chosen') ?>
    </section>

    <div class="avatar-studio__controls">
      <div class="wheels">
        <?= studio_direction_wheel($in, 'dir', 'Body direction') ?>
        <?= studio_direction_wheel($in, 'head', 'Head direction') ?>
      </div>
      <?= studio_chip_group($in, 'headonly', 'Headshot', ['1' => 'Head only']) ?>
      <?= studio_chip_group($in, 'gesture', 'Gesture', STUDIO_GESTURES) ?>
      <?= studio_chip_group($in, 'action', 'Action', STUDIO_ACTIONS) ?>
      <?= studio_chip_group($in, 'effect', 'Effect', STUDIO_EFFECT_CHIPS) ?>
      <?php if ($get('effect') !== '' && ! $studio['animated']): ?><p class="note" role="status">An effect moves, so a still shows only its first frame. Choose “Animated (apng)” under the figure string and the rest to see it move.</p><?php endif ?>
    </div>
  </div>

  <details class="panel"<?= count(array_intersect(array_keys($in), ['figure', 'frame', 'feet', 'skin', 'scale', 'anim', 'alpha'])) > 0 || ($studio['error'] ?? null) !== null ? ' open' : '' ?>>
    <summary>Figure string and the rest</summary>
    <div class="filters">
      <?= form_input('a-figure', 'figure', 'Figure', $figure, STUDIO_FIGURE, 'Parts like hr-100-61 joined by dots: letters, digits, dots and dashes.', 'text', true) ?>
      <?= form_input('a-action', 'action', 'Action', $get('action'), 'wav', implode(', ', array_keys(STUDIO_ACTIONS)).'; sig=N, crr=N, drk=N, wlk=2', 'text', false, 'a-actions') ?>
      <datalist id="a-actions"><?php foreach (array_keys(STUDIO_ACTIONS) as $a): ?><option value="<?= e($a) ?>"><?php endforeach ?></datalist>
      <?= form_input('a-effect', 'effect', 'Effect or dance', $get('effect'), 'dance.1', 'An id or a name; the list is long and open.') ?>
      <?= form_input('a-frame', 'frame', 'Frame', $get('frame'), '0', '0 or more', 'number') ?>
      <?= form_input('a-feet', 'feet', 'Feet', $get('feet'), '5', '0 to 40', 'number') ?>
      <?= form_input('a-skin', 'skin', 'Skin', $get('skin'), '', 'A palette id or six hex digits.') ?>
      <?= studio_common_fields($in) ?>
      <div class="filters__actions"><button class="button button--primary" type="submit">Draw</button></div>
    </div>
  </details>
</form>

<?php if ($strip !== []): ?>
<section class="block" aria-labelledby="strip">
  <h2 class="section-title" id="strip"><span>All directions</span> The same look, turned eight ways</h2>
  <ul class="tiles tiles--strip">
    <?php foreach ($strip as $tile): ?><?= studio_tile_html($tile, 'The avatar facing direction '.substr($tile['label'], 10)) ?><?php endforeach ?>
  </ul>
</section>
<?php endif ?>

<?php
how_this_page_works(__FILE__, [
    'Every control is a button in one GET form, so the page works without a script: a chip or a wheel button sends pick=field:value, the page applies it and redirects to an address that holds just the state.',
    'studio_avatar() calls render()->avatar($figure) and adds each option you set; the SDK refuses what the server would, and the page says so in words.',
    'The eight directions are eight addresses from the same builder, loaded lazily. Each tile’s code is the code that built it.',
    'The pictures are loaded by your browser from the URLs; this page makes no request for them, and no key or name is involved.',
], []);
page_end();
