<?php

declare(strict_types=1);

/*
 * The furniture catalogue: /furni.php?q=throne&category=chair&type=floor&rare=1&sort=name
 *
 * Read the visitor's choices → ask the SDK for one page → show the cards and a "Next" link.
 */

use Furni\Enums\FurniType;
use Furni\Exceptions\InvalidCursorException;
use Furni\FurniSort;

require __DIR__.'/../bootstrap.php';

// 1. Read the visitor's choices. Values we don't recognise are ignored rather than sent.
$sorts = ['-release' => 'Newest first', 'release' => 'Oldest first', 'name' => 'Name, A–Z', '-name' => 'Name, Z–A'];

$q = input('q', 60);
$category = input('category', 40);
if ($category !== null && ! preg_match('/^[a-z0-9_]+$/', $category)) {
    $category = null;
}
$type = input('type');
if ($type !== 'floor' && $type !== 'wall') {
    $type = null;
}
$rareOnly = input('rare') === '1';
$sort = input('sort') ?? '-release';
if (! isset($sorts[$sort])) {
    $sort = '-release';
}
$cursor = input('cursor', 500);

// The current choices, for links. The cursor is not one of them: it belongs to one page.
$filters = array_filter(['q' => $q, 'category' => $category, 'type' => $type, 'rare' => $rareOnly ? '1' : null, 'sort' => $sort === '-release' ? null : $sort]);

// 2. Ask the SDK.
// [how-this-page-works]
$furni = furni_client()->hotel(current_hotel())->furni();

$query = $furni
    ->filter(category: $category, type: $type === null ? null : FurniType::from($type), rare: $rareOnly ? true : null, nameContains: $q)
    ->sortBy(FurniSort::from($sort));

try {
    $page = $query->page(limit: 24, cursor: $cursor);
} catch (InvalidCursorException) {
    // A cursor only continues the exact query that made it (this is an old or edited link).
    header('Location: '.url('/furni.php', $filters + ['expired' => '1']));
    exit;
}

$categories = $furni->categories()->list();   // for the menu; the server caches it for an hour

// Nothing contains that name? A ranked, fuzzy search may still find what the visitor meant.
// It depends on the empty answer, so it runs afterwards.
$closest = null;
if ($page->isEmpty() && $q !== null && mb_strlen($q) >= 2) {
    $closest = $furni->search($q)->take(8)->list();
}
// [/how-this-page-works]

// 3. Show it.
$hotel = current_hotel();
page_start($q === null ? 'Furniture catalogue' : 'Furni matching “'.$q.'”', 'furni');
?>
<header class="page-head">
  <p class="eyebrow">Catalogue · <?= e(hotel_name($hotel)) ?></p>
  <h1>Find that furni</h1>
  <p class="lede">Every item <?= e(hotel_name($hotel)) ?> carries, with names in its language.</p>
</header>

<?php if (input('expired') !== null): ?>
  <p class="notice" role="status">That page link had expired, so here is the first page.</p>
<?php endif ?>

<form class="filters" method="get" action="/furni.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <div class="field field--grow">
    <label for="f-q">Name contains</label>
    <input id="f-q" type="search" name="q" value="<?= e($q) ?>" maxlength="60" placeholder="e.g. throne">
  </div>
  <div class="field">
    <label for="f-category">Category</label>
    <select id="f-category" name="category">
      <option value="">Any category</option>
      <?php foreach ($categories as $row): ?>
        <option value="<?= e($row->category) ?>"<?= $row->category === $category ? ' selected' : '' ?>><?= label($row->category) ?> (<?= e($row->itemCount) ?>)</option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="f-type">Placement</label>
    <select id="f-type" name="type">
      <option value="">Floor and wall</option>
      <option value="floor"<?= $type === 'floor' ? ' selected' : '' ?>>Floor</option>
      <option value="wall"<?= $type === 'wall' ? ' selected' : '' ?>>Wall</option>
    </select>
  </div>
  <div class="field">
    <label for="f-sort">Order</label>
    <select id="f-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <label class="check"><input type="checkbox" name="rare" value="1"<?= $rareOnly ? ' checked' : '' ?>> Rares only</label>
  <div class="filters__actions">
    <button class="button button--primary" type="submit">Show furni</button>
    <?php if ($filters !== []): ?><a class="button button--ghost" href="<?= e(url('/furni.php')) ?>">Clear</a><?php endif ?>
  </div>
</form>

<p class="results-head">
  <?php if ($page->total !== null): ?><b><?= plural($page->total, 'furni', 'furni') ?></b> <?= $filters === [] ? 'in this catalogue' : 'match' ?><?php endif ?>
  <?= $cursor !== null ? ' · a later page' : '' ?>
</p>

<?php if ($page->isEmpty()): ?>
  <div class="empty-state">
    <h2>No furni match that on <?= e(hotel_name($hotel)) ?></h2>
    <p>This is the hotel’s own catalogue, so items it doesn’t carry aren’t listed. Try fewer filters or another spelling.</p>
    <?php if ($closest !== null && ! $closest->isEmpty()): ?>
      <h3>Closest names, on any hotel</h3>
      <ul class="grid grid--cards">
        <?php foreach ($closest as $match): ?>
          <?php furni_card($match, 'matched “'.$match->matchedName.'”') ?>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
  </div>
<?php else: ?>
  <ul class="grid grid--cards">
    <?php foreach ($page as $entry): ?>
      <?php furni_card($entry) ?>
    <?php endforeach ?>
  </ul>
<?php endif ?>

<?php pager($page, '/furni.php', $filters, $cursor === null) ?>

<?php
$reports = ['Catalogue page' => $page->execution(), 'Category menu' => $categories->execution()];
if ($closest !== null) {
    $reports['Fuzzy search'] = $closest->execution();
}
how_this_page_works(__FILE__, [
    'One page is one request. “Next” passes back the cursor from this page unchanged; changing a filter or the hotel starts again from the first page.',
    'On a hotel, the catalogue is that hotel’s catalogue: items it doesn’t carry are left out.',
    'Cards use only what the catalogue returns: no request per card.',
    'Failures that aren’t handled here (an outage, a rate limit) become an error page in bootstrap.php, never an empty result.',
], $reports);
page_end();
