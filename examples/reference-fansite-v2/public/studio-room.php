<?php

declare(strict_types=1);

/*
 * The room studio: /studio-room.php?preset=lounge
 *
 * A room is a small document: a plan of tiles, a door, a floor and wallpaper, and items in places.
 * This page builds a RoomSpec from the form, shows its code and JSON, and draws it through
 * render()->postedRoom(): the spec travels in a POST body and nothing is stored.
 */

use Furni\Exceptions\FurniException;
use Furni\Render\Render;

require __DIR__.'/../bootstrap.php';

/** @var array<string, mixed> $in */
$in = array_filter($_GET, static fn(mixed $v): bool => is_string($v));
$presetKey = studio_opt($in, 'preset', 12);
$preset = STUDIO_ROOMS[$presetKey ?? ''] ?? STUDIO_ROOMS['lounge'];
$pick = static fn(string $name, string $default): string => is_string($in[$name] ?? null) ? $in[$name] : $default;

// [how-this-page-works]
$room = studio_room($in);
$getUrl = $room['spec'] === null ? null : Render::at(site_config()['render_base'])->room($room['spec']);
// [/how-this-page-works]

// The editor asks for just the code and the spec after each edit, so they stay beside the picture.
if (($in['parts'] ?? '') === 'code') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'error' => $room['error'],
        'code' => $room['code'] === '' ? null : $room['code'].";\n\n".STUDIO_ROOM_CODE_TAIL,
        'json' => $room['json'] === null ? null : json_encode(json_decode($room['json'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
    ], JSON_UNESCAPED_SLASHES);
    exit;
}
$editor = $room['spec'] !== null && studio_room_editor_enabled();
$addressLength = $getUrl === null ? 0 : $getUrl->urlLength();

// Saving is the operator's switch: off, the page makes no keyed call and sets no cookie.
$save = site_config()['studio_save'];
$token = $save ? studio_csrf_token() : '';
$notice = studio_notice(studio_opt($in, 'notice', 12) ?? '');
$stored = null;
$storedError = null;
if ($save) {
    try {
        $stored = studio_saved_rooms(furni_client());
    } catch (FurniException $e) {
        $storedError = $e;
    }
}

page_start('Room studio', 'studio', noindex: true);
$needs = studio_needs_render();
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/studio.php')) ?>">Studio</a> / <span>Room</span></nav>

<header class="page-head">
  <p class="eyebrow">Render studio</p>
  <h1>Room</h1>
  <p class="lede">A room is a <strong>spec</strong>: a plan of tiles, a door, decor and items. Change it, and see the PHP that builds it and the picture it renders.</p>
</header>

<?php if ($needs !== null): ?><p class="avail avail--not-covered" role="status"><?= e($needs) ?></p><?php endif ?>

<nav class="tabs" aria-label="Presets">
  <?php foreach (STUDIO_ROOMS as $key => $p): ?>
    <a href="<?= e(url('/studio-room.php', ['preset' => $key])) ?>"<?= ($presetKey ?? 'lounge') === $key && ! isset($in['plan']) ? ' aria-current="page"' : '' ?>><?= e($p['label']) ?></a>
  <?php endforeach ?>
</nav>

<?php if ($editor): ?>
<?= studio_room_editor_html($in) ?>
<?php endif ?>

<form class="filters" method="get" action="/studio-room.php">
  <div class="field field--grow"><label for="r-plan">Plan</label><textarea id="r-plan" name="plan" rows="7" cols="26" spellcheck="false"><?= e($pick('plan', $preset['plan'])) ?></textarea><small>One row per line: x is no tile, 0 to 9 and a to v are tile heights. Up to <?= e(STUDIO_ROOM_MAX_ROWS) ?> rows.</small></div>
  <div class="field field--grow"><label for="r-items">Items</label><textarea id="r-items" name="items" rows="7" cols="26" spellcheck="false"><?= e($pick('items', $preset['items'])) ?></textarea><small>One per line: classname x y [direction] [state]; a wall item is classname :w=x,y l=a,b side (right wall <code>:w=4,0 … r</code>, left wall <code>:w=0,4 … l</code>). Up to <?= e(STUDIO_ROOM_MAX_ITEMS) ?>.</small></div>
  <?= form_input('r-door', 'door', 'Door', $pick('door', $preset['door']), '1,1', 'x,y of a tile') ?>
  <?= form_input('r-floor', 'floor', 'Floor', $pick('floor', $preset['floor']), '111', 'An official id') ?>
  <?= form_input('r-wall', 'wall', 'Wallpaper', $pick('wall', $preset['wall']), '201', 'An official id') ?>
  <?php $landscapes = studio_landscape_choices();
$land = $pick('land', $preset['land']); ?>
  <?= $landscapes !== [] && isset($landscapes[$land]) ? form_select('r-land', 'land', 'Landscape', $land, $landscapes, 'Seen through a window') : form_input('r-land', 'land', 'Landscape', $land, '3.4', 'sky.scene, seen through a window') ?>
  <?= form_input('r-wallh', 'wallh', 'Wall height', $pick('wallh', ''), '2.5', 'Optional') ?>
  <div class="field"><label for="r-hide">Walls</label><label class="check"><input id="r-hide" type="checkbox" name="hidewalls" value="1"<?= ($in['hidewalls'] ?? '') === '1' ? ' checked' : '' ?>> Hide walls</label></div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Draw</button></div>
</form>

<section class="block" aria-labelledby="result">
  <h2 class="section-title" id="result"><span>Result</span> The room and its spec</h2>
  <?php if ($room['spec'] === null): ?>
    <p class="avail avail--not-covered" role="status"><?= e($room['error'] ?? 'No room.') ?></p>
  <?php else: ?>
    <?php if (! $editor): ?><div class="studio__stage"><img class="studio__img" src="<?= e(url('/studio-room-image.php', studio_room_query($in))) ?>" alt="The room as drawn" data-fallback></div><?php endif ?>
    <p class="note">Your browser loads this picture from this site, which sends the spec to the render route in a POST body: <strong>nothing is stored</strong>, and it costs nothing. A small room also fits in an address:</p>
    <?php if ($getUrl !== null && $addressLength <= 2000): ?>
      <p><code class="studio__url"><?= e($getUrl->url()) ?></code></p>
    <?php else: ?>
      <p class="note">This room is too big for an address (<?= e(number_format($addressLength)) ?> characters), so it can only be sent in a body.</p>
    <?php endif ?>
    <p class="note">The PHP that builds it:</p>
    <pre><code data-room-code><?= e($room['code'].";\n\n".STUDIO_ROOM_CODE_TAIL) ?></code></pre>
    <details class="table-view"><summary>The spec as JSON</summary><pre><code data-room-json><?= e((string) json_encode(json_decode((string) $room['json'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></code></pre></details>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="saved">
  <h2 class="section-title" id="saved"><span>Saved rooms</span> Stored under this app</h2>
  <?php if (! $save): ?>
    <p class="note">Saving is off on this site. A saved room is the one keyed write in the render API: it costs 3, uses the app’s secret key and its stored-room quota, and its picture gets a public address anyone can load. The operator turns it on with <code>FURNI_STUDIO_SAVE=1</code>. Drawing a room, above, stores nothing.</p>
  <?php else: ?>
    <?php if ($notice !== null): ?><p class="avail avail--partial" role="status"><?= e($notice) ?></p><?php endif ?>
    <?php if ($room['spec'] !== null): ?>
      <form method="post" action="/studio-room-save.php" class="filters">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <?php foreach (studio_room_query($in) as $name => $value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach ?>
        <p class="note">Saving this room costs 3 and stores its spec under this app (at most <?= e(STUDIO_SAVED_MAX) ?> at once here). The same spec is stored once.</p>
        <div class="filters__actions"><button class="button" type="submit">Save this room</button></div>
      </form>
    <?php endif ?>
    <?php if ($storedError !== null): ?>
      <?php problem_box(describe_failure($storedError)) ?>
    <?php elseif ($stored === []): ?>
      <p class="note">Nothing stored yet.</p>
    <?php elseif ($stored !== null): ?>
      <ul class="rows">
        <?php foreach ($stored as $saved): ?>
          <li>
            <span><span class="art art--room"><img src="<?= e($saved->webp) ?>" alt="A saved room" loading="lazy" data-fallback></span> <code><?= e($saved->id) ?></code><br><span class="muted">stored <?= e($saved->createdAt->format('j M Y, H:i')) ?> UTC · <a href="<?= e($saved->png) ?>">its public picture</a></span></span>
            <form method="post" action="/studio-room-delete.php">
              <input type="hidden" name="token" value="<?= e($token) ?>"><input type="hidden" name="id" value="<?= e($saved->id) ?>">
              <button class="button" type="submit">Delete</button>
            </form>
          </li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
  <?php endif ?>
</section>

<?php
how_this_page_works(__FILE__, [
    'The form builds a RoomSpec (plan, door, decor, items); a line the SDK or the contract would refuse is a sentence here.',
    'The picture is drawn by posting the spec (render()->postedRoom()) from a second route; nothing is stored. Saving a room to your app is a different, keyed call (cost 3): it is off unless the operator turns it on, and then it answers only this site’s own forms.',
    'A small spec also fits in an address (render()->room()); the page shows it when it does.',
], []);
page_end();
