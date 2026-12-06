<?php

declare(strict_types=1);

/*
 * The avatar studio: /studio-avatar.php?figure=…&gesture=sml&dir=2
 *
 * Every option is a query parameter, so the address of this page describes the picture. The picture
 * is the URL the SDK's render()->avatar() builds.
 */

require __DIR__.'/../bootstrap.php';

/** @var array<string, mixed> $in */
$in = array_filter($_GET, static fn(mixed $v): bool => is_string($v));
$figure = studio_opt($in, 'figure', 200) ?? STUDIO_FIGURE;

// [how-this-page-works]
$studio = studio_avatar($in, site_config()['render_base']);
// [/how-this-page-works]

$directions = array_combine(range(0, 7), array_map(static fn(int $d): string => (string) $d, range(0, 7)));
page_start('Avatar studio', 'studio', noindex: true);
$needs = studio_needs_render();
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/studio.php')) ?>">Studio</a> / <span>Avatar</span></nav>

<header class="page-head">
  <p class="eyebrow">Render studio</p>
  <h1>Avatar</h1>
  <p class="lede">A look is a <strong>figure</strong>: parts like <code>hr-100-61</code> joined by dots. Change what it does, and see the address.</p>
</header>

<?php if ($needs !== null): ?><p class="avail avail--not-covered" role="status"><?= e($needs) ?></p><?php endif ?>

<form class="filters" method="get" action="/studio-avatar.php">
  <?= form_input('a-figure', 'figure', 'Figure', $figure, STUDIO_FIGURE, 'Letters, digits, dots and dashes.', 'text', true) ?>
  <?= form_select('a-dir', 'dir', 'Body direction', is_string($in['dir'] ?? null) ? $in['dir'] : '', ['' => 'Default'] + $directions) ?>
  <?= form_select('a-head', 'head', 'Head direction', is_string($in['head'] ?? null) ? $in['head'] : '', ['' => 'Default'] + $directions) ?>
  <?= form_select('a-gesture', 'gesture', 'Gesture', is_string($in['gesture'] ?? null) ? $in['gesture'] : '', ['' => 'None'] + STUDIO_GESTURES) ?>
  <?= form_input('a-action', 'action', 'Action', is_string($in['action'] ?? null) ? $in['action'] : '', 'wav', implode(', ', array_keys(STUDIO_ACTIONS)).'; sig=N, crr=N, drk=N, wlk=2', 'text', false, 'a-actions') ?>
  <datalist id="a-actions"><?php foreach (array_keys(STUDIO_ACTIONS) as $a): ?><option value="<?= e($a) ?>"><?php endforeach ?></datalist>
  <?= form_input('a-effect', 'effect', 'Effect or dance', is_string($in['effect'] ?? null) ? $in['effect'] : '', 'dance.1', 'An id or a name; the list is long and open.') ?>
  <?= form_input('a-frame', 'frame', 'Frame', is_string($in['frame'] ?? null) ? $in['frame'] : '', '0', '0 or more', 'number') ?>
  <?= form_input('a-feet', 'feet', 'Feet', is_string($in['feet'] ?? null) ? $in['feet'] : '', '5', '0 to 40', 'number') ?>
  <?= form_input('a-skin', 'skin', 'Skin', is_string($in['skin'] ?? null) ? $in['skin'] : '', '', 'A palette id or six hex digits.') ?>
  <div class="field"><label for="a-headonly">Headshot</label><label class="check"><input id="a-headonly" type="checkbox" name="headonly" value="1"<?= ($in['headonly'] ?? '') === '1' ? ' checked' : '' ?>> Head only</label></div>
  <?= studio_common_fields($in) ?>
  <div class="filters__actions"><button class="button button--primary" type="submit">Draw</button></div>
</form>

<section class="block" aria-labelledby="result">
  <h2 class="section-title" id="result"><span>Result</span> The picture and its address</h2>
  <?= studio_picture($studio, 'An avatar drawn from the figure above') ?>
</section>

<?php
how_this_page_works(__FILE__, [
    'The options come from the query string, so this page’s own address describes the picture and can be shared.',
    'studio_avatar() calls render()->avatar($figure) and adds each option you set; the SDK refuses what the server would, and the page says so in words.',
    'The picture is loaded by your browser from the URL; this page makes no request for it, and no key or name is involved.',
], []);
page_end();
