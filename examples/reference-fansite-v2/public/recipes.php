<?php

declare(strict_types=1);

/*
 * Recipes, one page at a time: /recipes.php, or ?ingredient=bazaar_c17_dyeblue for
 * "what can I make with this?". Filter values are classnames from links on other pages.
 */

use Furni\Exceptions\InvalidCursorException;

require __DIR__.'/../bootstrap.php';

$ingredient = input('ingredient', 100);
if ($ingredient !== null && ! preg_match('/^[A-Za-z0-9_*\-]+$/', $ingredient)) {
    $ingredient = null;
}
$cursor = input('cursor', 500);
$filters = array_filter(['ingredient' => $ingredient]);

// [how-this-page-works]
$query = furni_client()->hotel(current_hotel())->recipes()->filter(ingredient: $ingredient);

try {
    $page = $query->page(limit: 20, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/recipes.php', $filters + ['expired' => '1']));
    exit;
}
// [/how-this-page-works]

page_start($ingredient === null ? 'Every recipe' : 'What you can make with it', 'crafting');
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/crafting.php')) ?>">Crafting</a></nav>
<header class="page-head">
  <p class="eyebrow">Recipe notebook</p>
  <?php if ($ingredient === null): ?>
    <h1>Every recipe</h1>
  <?php else: ?>
    <h1>What you can make with it</h1>
    <p class="lede">Recipes that use <a href="<?= e(url('/item.php', ['cn' => $ingredient])) ?>"><code><?= e($ingredient) ?></code></a>. <a href="<?= e(url('/recipes.php')) ?>">Show all recipes</a></p>
  <?php endif ?>
</header>

<?php if ($page->isEmpty()): ?>
  <div class="empty-state"><h2>No recipes here</h2><p><?= $ingredient !== null ? 'Nothing uses this furni as an ingredient.' : 'Furni.info returned no recipes.' ?></p></div>
<?php else: ?>
  <div class="recipes">
    <?php foreach ($page as $entry): ?>
      <?php recipe_card($entry->summary->output, $entry->summary->outputQuantity, $entry->summary->table, $entry->summary->ingredients, $entry->summary->valuation) ?>
    <?php endforeach ?>
  </div>
<?php endif ?>

<?php pager($page, '/recipes.php', $filters, $cursor === null) ?>

<?php
how_this_page_works(__FILE__, [
    'One request per page. Each recipe arrives with its output, table and ingredients as named references, so nothing else is fetched to show them.',
    'On a hotel, “at least” means an ingredient had no price there: the cost is a lower bound.',
], ['One page of recipes' => $page->execution()]);
page_end();
