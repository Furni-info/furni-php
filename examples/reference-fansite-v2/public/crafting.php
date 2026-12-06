<?php

declare(strict_types=1);

/*
 * Crafting: every crafting table and how many recipes it has.
 */

use Furni\Exceptions\InvalidCursorException;

require __DIR__.'/../bootstrap.php';

$cursor = input('cursor', 500);

// [how-this-page-works]
$tables = furni_client()->hotel(current_hotel())->recipes()->tables();

try {
    $page = $tables->page(limit: 24, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/crafting.php', ['expired' => '1']));
    exit;
}
// A table with 0 recipes hasn't been read yet: it doesn't mean the table crafts nothing.
// [/how-this-page-works]

page_start('Crafting', 'crafting');
?>
<header class="page-head">
  <p class="eyebrow">Crafting</p>
  <h1>The recipe notebook</h1>
  <p class="lede">What goes into it? Every crafting table, what it makes, and the ingredients behind each recipe.</p>
  <p><a class="button button--ghost" href="<?= e(url('/recipes.php')) ?>">Browse every recipe →</a></p>
</header>

<?php if ($page->isEmpty()): ?>
  <p class="empty">No crafting tables are known right now.</p>
<?php else: ?>
  <ul class="grid grid--cards">
    <?php foreach ($page as $table): ?>
      <li class="card">
        <a class="card__link" href="<?= e(url('/table.php', ['cn' => $table->table->id])) ?>">
          <?= art(furni_image($table->table->id), '', 'card', ref_name($table->table), furni_srcset($table->table->id)) ?>
          <span class="card__name"><?= e(ref_name($table->table)) ?></span>
          <span class="card__meta"><?= $table->recipeCount === 0 ? 'Recipes not read yet' : plural($table->recipeCount, 'recipe', 'recipes') ?></span>
        </a>
      </li>
    <?php endforeach ?>
  </ul>
<?php endif ?>

<?php pager($page, '/crafting.php', [], $cursor === null) ?>

<?php
how_this_page_works(__FILE__, [
    'One request lists the tables with their recipe counts.',
    'Recipes are observed on NL and are the same on every hotel. The hotel localizes the names.',
], ['One page of tables' => $page->execution()]);
page_end();
