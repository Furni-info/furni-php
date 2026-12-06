<?php

declare(strict_types=1);

/*
 * How to craft one item: /recipe.php?output=bazaar_c17_curtainblue, with every alternative recipe.
 */

require __DIR__.'/../bootstrap.php';

$output = input('output', 100);
if ($output === null) {
    not_found('Which recipe?', 'This page needs an output classname, like ?output=bazaar_c17_curtainblue.');
}

// [how-this-page-works]
$recipe = furni_client()->hotel(current_hotel())->recipes()->find($output);

if ($recipe === null) {
    not_found('No recipe makes that', 'Furni.info knows no recipe whose output is “'.$output.'”. Many furni aren’t craftable.');
}
// [/how-this-page-works]

$d = $recipe->detail;
$name = ref_name($d->output);

page_start('How to craft '.$name, 'crafting');
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <a href="<?= e(url('/crafting.php')) ?>">Crafting</a> <span aria-hidden="true">/</span>
  <a href="<?= e(url('/table.php', ['cn' => $d->table->id])) ?>"><?= e(ref_name($d->table)) ?></a>
</nav>

<header class="page-head page-head--split">
  <div>
    <p class="eyebrow">Recipe</p>
    <h1>How to craft <?= e($name) ?></h1>
    <p class="lede">One craft makes <b><?= e($d->outputQuantity) ?></b>. <a href="<?= e(url('/item.php', ['cn' => $d->output->id])) ?>">See the furni →</a></p>
  </div>
  <div class="stage stage--small"><?= art(furni_image($d->output->id, 2), $name, 'hero') ?></div>
</header>

<section class="block" aria-labelledby="main-recipe">
  <h2 class="section-title" id="main-recipe"><span>The recipe</span> Ingredients and table</h2>
  <div class="recipes">
    <?php recipe_card($d->output, $d->outputQuantity, $d->table, $d->ingredients, $d->valuation, showOutput: false) ?>
  </div>
</section>

<?php if ($d->alternatives !== []): ?>
<section class="block" aria-labelledby="alternatives">
  <h2 class="section-title" id="alternatives"><span>Alternatives</span> Other ways to make it</h2>
  <div class="recipes">
    <?php foreach ($d->alternatives as $alternative): ?>
      <?php recipe_card($alternative->output, $alternative->outputQuantity, $alternative->table, $alternative->ingredients, $alternative->valuation, showOutput: false) ?>
    <?php endforeach ?>
  </div>
</section>
<?php endif ?>

<?php
how_this_page_works(__FILE__, [
    'One request: the recipe for this output and every alternative (another table, or other ingredients). The SDK never picks one for you.',
], ['One recipe with its alternatives' => $recipe->execution()]);
page_end();
