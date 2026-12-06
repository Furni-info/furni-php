<?php

declare(strict_types=1);

/*
 * The furni viewer: /studio-furni.php?cn=throne&state=active&dir=2
 *
 * Every option is a query parameter. The picture is the URL the SDK's render()->furni() builds.
 */

require __DIR__.'/../bootstrap.php';

/** @var array<string, mixed> $in */
$in = array_filter($_GET, static fn(mixed $v): bool => is_string($v));
$classname = studio_opt($in, 'cn', 100) ?? 'throne';

// [how-this-page-works]
$studio = studio_furni($in, site_config()['render_base']);
// [/how-this-page-works]

$directions = array_combine(range(0, 7), array_map(static fn(int $d): string => (string) $d, range(0, 7)));
page_start('Furni viewer', 'studio', noindex: true);
$needs = studio_needs_render();
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/studio.php')) ?>">Studio</a> / <span>Furni</span></nav>

<header class="page-head">
  <p class="eyebrow">Render studio</p>
  <h1>Furni</h1>
  <p class="lede">An item by its classname, in a direction and a state. <a href="<?= e(url('/furni.php')) ?>">Find a classname in the catalogue</a>.</p>
</header>

<?php if ($needs !== null): ?><p class="avail avail--not-covered" role="status"><?= e($needs) ?></p><?php endif ?>

<form class="filters" method="get" action="/studio-furni.php">
  <?= form_input('f-cn', 'cn', 'Classname', $classname, 'throne', 'The item’s classname.', 'text', true) ?>
  <?= form_select('f-dir', 'dir', 'Direction', is_string($in['dir'] ?? null) ? $in['dir'] : '', ['' => 'Default'] + $directions) ?>
  <?= form_input('f-state', 'state', 'State', is_string($in['state'] ?? null) ? $in['state'] : '', 'active', 'idle or active, or the item’s own.', 'text', false, 'f-states') ?>
  <datalist id="f-states"><option value="idle"><option value="active"></datalist>
  <?= form_input('f-frame', 'frame', 'Frame', is_string($in['frame'] ?? null) ? $in['frame'] : '', '0', '0 or more', 'number') ?>
  <div class="field"><label for="f-shadow">Shadow</label><label class="check"><input id="f-shadow" type="checkbox" name="shadow" value="0"<?= ($in['shadow'] ?? '') === '0' ? ' checked' : '' ?>> No shadow</label></div>
  <?= studio_common_fields($in) ?>
  <div class="filters__actions"><button class="button button--primary" type="submit">Draw</button></div>
</form>

<section class="block" aria-labelledby="result">
  <h2 class="section-title" id="result"><span>Result</span> The picture and its address</h2>
  <?= studio_picture($studio, 'The furni '.$classname.' as drawn') ?>
</section>

<?php
how_this_page_works(__FILE__, [
    'The options come from the query string, so this page’s own address describes the picture.',
    'studio_furni() calls render()->furni($classname) and adds each option you set, then scale() and, only if you ask for an animation, an apng or gif format.',
    'The picture is loaded by your browser from the URL; this page makes no request for it, and no key is involved.',
], []);
page_end();
