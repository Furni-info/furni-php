<?php

declare(strict_types=1);

/*
 * One crafting table and everything it makes: /table.php?cn=bazaar_c17_colourbucket
 */

use Furni\Data\Recipes\CraftingTable;
use Furni\Exceptions\FurniException;
use Furni\Results\Page;

require __DIR__.'/../bootstrap.php';

$classname = input('cn', 100);
if ($classname === null) {
    not_found('Which table?', 'This page needs a classname, like ?cn=bazaar_c17_colourbucket.');
}

// [how-this-page-works]
$client = furni_client();
$recipes = $client->hotel(current_hotel())->recipes();

// The table (all of its recipes, every page) and a few other tables, together.
// concurrentlySettled() hands back a failed task's exception as its result: the side list is
// optional and shows its failure in place; the table is the page, so its failure is rethrown.
$results = $client->concurrentlySettled(
    fn() => $recipes->table($classname)->find(),
    fn() => $recipes->tables()->page(limit: 8),
);
[$table, $others] = [$results[0], $results[1]];

if ($table instanceof FurniException) {
    throw $table;
}

if (! $table instanceof CraftingTable) {
    not_found('That’s not a crafting table', 'Furni.info knows no crafting table with the classname “'.$classname.'”.');
}
// A table whose recipes haven't been read comes back empty with the reason "recipes-not-read":
// $table->recipesNotRead() tells it apart from a table that really has no recipes.
// [/how-this-page-works]

$name = ref_name($table->table);
page_start($name, 'crafting');
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/crafting.php')) ?>">Crafting</a></nav>

<header class="page-head page-head--split">
  <div>
    <p class="eyebrow">Crafting table</p>
    <h1><?= e($name) ?></h1>
    <p class="lede">
      <?= $table->recipesNotRead() ? 'Furni.info hasn’t read this table’s recipes yet.' : 'It knows '.plural($table->recipeCount, 'recipe', 'recipes').'.' ?>
      <a href="<?= e(url('/item.php', ['cn' => $table->table->id])) ?>">See the table as furni →</a>
    </p>
  </div>
  <div class="stage stage--small"><?= art(furni_image($table->table->id, 2), $name, 'hero') ?></div>
</header>

<section class="block" aria-labelledby="makes">
  <h2 class="section-title" id="makes"><span>Recipes</span> What it makes</h2>
  <?php if ($table->recipesNotRead()): ?>
    <div class="state state--no-data" role="status"><strong>Not read yet</strong><span>This doesn’t mean the table crafts nothing, only that its recipes haven’t been collected yet.</span></div>
  <?php elseif ($table->isEmpty()): ?>
    <p class="empty">This table has no recipes.</p>
  <?php else: ?>
    <div class="recipes">
      <?php foreach ($table->recipes as $recipe): ?>
        <?php recipe_card($recipe->output, $recipe->outputQuantity, $recipe->table, $recipe->ingredients, $recipe->valuation, showTable: false) ?>
      <?php endforeach ?>
    </div>
  <?php endif ?>
</section>

<aside class="block" aria-labelledby="other-tables">
  <h2 class="section-title" id="other-tables"><span>More</span> Other tables</h2>
  <?php if ($others instanceof FurniException): ?>
    <?php problem_box(describe_failure($others)) ?>
  <?php elseif ($others instanceof Page): ?>
    <ul class="list list--inline">
      <?php foreach ($others as $other): ?>
        <li><a href="<?= e(url('/table.php', ['cn' => $other->table->id])) ?>"><?= e(ref_name($other->table)) ?></a></li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
</aside>

<?php
how_this_page_works(__FILE__, [
    'table()->find() loads every recipe of the table, following each page, or fails: it never shows part of a table as the whole. Null means it isn’t a crafting table.',
    'The table and the list of other tables are independent, so concurrentlySettled() fetches them together. A failed side list shows in its place; a failed table becomes an error page.',
], ['Table and other tables, concurrently' => $results->execution()]);
page_end();
