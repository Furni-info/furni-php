<?php

declare(strict_types=1);

/*
 * One furni: /item.php?cn=throne
 *
 * Its facts, how it's crafted (and what it helps craft), the bundles it came in, and its name on
 * every hotel.
 */

use Furni\Enums\FurniType;
use Furni\Exceptions\FurniException;
use Furni\FurniData;
use Furni\Results\ResultList;

require __DIR__.'/../bootstrap.php';

$classname = input('cn', 100);
if ($classname === null) {
    not_found('Which furni?', 'This page needs a classname, like ?cn=throne.');
}

// [how-this-page-works]
$item = furni_client()->hotel(current_hotel())->furni()
    ->with(FurniData::Names, FurniData::Recipes, FurniData::Bundles, FurniData::Market)
    ->allowPartial()
    ->find($classname);

if ($item === null) {
    not_found('We couldn’t find that furni', 'Furni.info has no item with the classname “'.$classname.'”.');
}

// allowPartial(): if one of the four extra requests failed, the page still shows, and that
// relation is "unavailable" instead of throwing. So check each one before reading it.
$names = $item->relation(FurniData::Names);
$recipes = $item->relation(FurniData::Recipes);
$bundles = $item->relation(FurniData::Bundles);
$market = $item->relation(FurniData::Market);
// Similar items: one more request, made only once the item is known to exist. Its failure never costs the page.
try {
    $similar = furni_client()->hotel(current_hotel())->furni()->item($classname)->similar()->take(6)->list();
} catch (FurniException $e) {
    $similar = $e;
}
// The stage's render metadata: directions and states, hotel-independent. One request; without it the page
// shows the still it always had.
try {
    $visual = furni_client()->furni()->item($classname)->visual()->get()->visual;
} catch (FurniException) {
    $visual = null;
}
$stage = furni_stage($classname, $visual);
// [/how-this-page-works]

$d = $item->detail;
$hotel = current_hotel();
$price = $d->catalog->listPrice;
// An unreleased item has no published name: its class name stands in, and the page says so.
$name = $item->name !== null && $item->name !== '' ? $item->name : $d->classname;

page_start($name, 'furni');
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <a href="<?= e(url('/furni.php')) ?>">Catalogue</a> <span aria-hidden="true">/</span>
  <a href="<?= e(url('/furni.php', ['category' => $d->category])) ?>"><?= label($d->category) ?></a>
</nav>

<article class="detail">
  <div class="detail__art">
    <?php if ($stage !== null): ?>
      <?php furni_stage_html($stage, $name) ?>
    <?php else: ?>
      <div class="stage stage--item"><?= art(furni_image($d->classname, 2), $name, 'hero') ?></div>
    <?php endif ?>
  </div>

  <div class="detail__copy">
    <p class="eyebrow"><?= label($d->category) ?><?= $d->line !== null ? ' · '.e($d->line).' line' : '' ?></p>
    <h1><?= e($name) ?></h1>
    <p class="classname"><code><?= e($d->classname) ?></code></p>
    <span class="badges">
      <?php if ($d->capabilities->rare): ?><span class="badge badge--rare">Rare</span><?php endif ?>
      <?php if ($d->capabilities->ltd): ?><span class="badge badge--ltd">LTD</span><?php endif ?>
      <?php if ($d->capabilities->tradeable): ?><span class="badge badge--soft">Tradeable</span><?php endif ?>
      <?php if ($d->capabilities->craftingTable): ?><span class="badge badge--craft">Crafting table</span><?php endif ?>
    </span>
    <p class="description"><?= $d->description === null ? '<span class="muted">No description in this hotel’s language.</span>' : e($d->description) ?></p>
    <?php if ($d->nameHotel === null): ?>
      <p class="note">Furni.info has no published name for this item yet, so its class name is shown.</p>
    <?php elseif ($d->nameHotel !== $hotel): ?>
      <p class="note">No name in <?= e(hotel_name($hotel)) ?>’s language yet, so this is the <?= e(strtoupper($d->nameHotel->value)) ?> name.</p>
    <?php endif ?>
    <?php if (! $d->isCarriedBy($hotel)): ?>
      <p class="note note--warn"><?= e(hotel_name($hotel)) ?>’s catalogue doesn’t carry this item, as last observed.</p>
    <?php endif ?>

    <dl class="facts">
      <div><dt>Catalogue price</dt><dd><?= $price === null ? 'No catalogue price' : e(number_format($price->credits)).' credits'.($price->diamonds > 0 ? ' + '.e(number_format($price->diamonds)).' diamonds' : '') ?></dd></div>
      <div><dt>Released</dt><dd><?= $d->catalog->releaseYear === null ? 'Unknown' : 'Around '.e($d->catalog->releaseYear) ?></dd></div>
      <div><dt>Size</dt><dd><?= $d->facts === null ? 'Unknown' : e($d->facts->dimensions->x.' × '.$d->facts->dimensions->y.' tiles') ?></dd></div>
      <div><dt>First spotted by Furni.info</dt><dd><?= day($d->observations->firstSeenAt) ?></dd></div>
      <div><dt>Market on <?= e(hotel_name($hotel)) ?></dt><dd>
        <?php if ($market->isLoaded()): ?>
          <?php $head = $item->market->head() ?>
          <?= e(price_head_view($head, $hotel)['value']) ?><?= $head !== null ? ' <span class="muted">· '.head_observed($head).'</span>' : '' ?>
        <?php else: ?>
          <span class="muted">Couldn’t load</span>
        <?php endif ?>
        <a href="<?= e(url('/item-market.php', ['cn' => $d->classname])) ?>">Market details →</a>
      </dd></div>
      <?php if ($d->type === FurniType::Clothing): ?>
        <div><dt>Worn on <?= e(hotel_name($hotel)) ?></dt><dd><a href="<?= e(url('/clothing.php', ['cn' => $d->classname])) ?>">Who wears it →</a></dd></div>
      <?php endif ?>
      <div><dt>In the shop</dt><dd><a href="<?= e(url('/shop-history.php', ['cn' => $d->classname], SHOP_HOTEL)) ?>">Its shop history on <?= e(hotel_name(SHOP_HOTEL)) ?> →</a></dd></div>
    </dl>
  </div>
</article>

<section class="block" aria-labelledby="crafting">
  <h2 class="section-title" id="crafting"><span>Crafting</span> Made with, made from</h2>
  <?php if (! $recipes->isLoaded()): ?>
    <?php relation_problem($recipes) ?>
  <?php elseif ($item->recipes->isEmpty()): ?>
    <p class="empty">No crafting recipes involve this furni.</p>
  <?php else: ?>
    <div class="recipes">
      <?php foreach ($item->recipes->asOutput as $recipe): ?>
        <?php recipe_card($recipe->output, $recipe->outputQuantity, $recipe->table, $recipe->ingredients, $recipe->valuation, showOutput: false) ?>
      <?php endforeach ?>
      <?php foreach (array_slice($item->recipes->asIngredient, 0, 6) as $recipe): ?>
        <?php recipe_card($recipe->output, $recipe->outputQuantity, $recipe->table, $recipe->ingredients, $recipe->valuation) ?>
      <?php endforeach ?>
    </div>
    <?php if ($item->recipes->asIngredient !== []): ?>
      <p class="more"><a href="<?= e(url('/recipes.php', ['ingredient' => $d->classname])) ?>">Every recipe that uses it →</a></p>
    <?php endif ?>
    <?php if ($item->recipes->isTable): ?>
      <p class="more"><a href="<?= e(url('/table.php', ['cn' => $d->classname])) ?>">It’s a crafting table: see what it makes →</a></p>
    <?php endif ?>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="bundles">
  <h2 class="section-title" id="bundles"><span>Bundles</span> Found in these room bundles</h2>
  <?php if (! $bundles->isLoaded()): ?>
    <?php relation_problem($bundles) ?>
  <?php elseif ($item->bundles->isEmpty()): ?>
    <p class="empty">Not part of any bundle Furni.info has seen.</p>
  <?php else: ?>
    <ul class="list">
      <?php foreach ($item->bundles as $membership): ?>
        <li><a href="<?= e(url('/bundle.php', ['code' => $membership->bundle->id])) ?>"><?= e($membership->name) ?></a>
          <span class="muted">— <?= e($membership->quantity) ?>× in a bundle of <?= plural($membership->furniCount, 'different furni', 'different furni') ?></span></li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="names">
  <h2 class="section-title" id="names"><span>Around the hotels</span> What it’s called elsewhere</h2>
  <?php if (! $names->isLoaded()): ?>
    <?php relation_problem($names) ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="names">
        <thead><tr><th scope="col">Hotel</th><th scope="col">Name</th></tr></thead>
        <tbody>
          <?php foreach ($item->names as $row): ?>
            <tr<?= $row->hotel === $hotel ? ' class="is-current"' : '' ?>>
              <th scope="row"><?= e(hotel_name($row->hotel)) ?></th>
              <td><?= $row->name === null ? '<span class="muted">No name in this language yet</span>' : e($row->name) ?></td>
            </tr>
          <?php endforeach ?>
        </tbody>
      </table>
    </div>
  <?php endif ?>
</section>

<?php if ($similar instanceof ResultList && ! $similar->isEmpty()): ?>
<section class="block" aria-labelledby="similar">
  <h2 class="section-title" id="similar"><span>Similar</span> You may also look at</h2>
  <ul class="grid grid--cards">
    <?php foreach ($similar as $other): ?>
      <?php if ($other instanceof Furni\Data\Furni\SimilarItem) {
          similar_card($other);
      } ?>
    <?php endforeach ?>
  </ul>
  <p class="note">By line, category, price band and what is listed alongside it, best first. Prices are this hotel’s, where Furni.info has seen one.</p>
</section>
<?php elseif ($similar instanceof FurniException): ?>
<p class="avail avail--unavailable" role="status">Similar items couldn’t be loaded just now; the rest of this page is unaffected.</p>
<?php endif ?>

<?php
how_this_page_works(__FILE__, [
    'with() names the extra data the page shows. The SDK fetches the item first and, only once it exists, the four relations together. A misspelt classname costs one request.',
    'The picture is animated where the item animates: furni()->item($cn)->visual() says which directions and states exist, and render()->furni($cn)->direction()->state()->format(RenderFormat::Apng) builds each address. A still is the paused view.',
    'One more request after the item: furni()->item($cn)->similar()->take(6)->list(). An item with nothing similar is an empty list and the section is left out.',
    'FurniData::Market is this hotel’s price head: each hotel is its own economy, so it needs a hotel context. ->head() is null when the item was never priced here.',
    'find() returns null only when the item doesn’t exist. An outage or a bad key still throws, and becomes an error page, never “not found”.',
    'Bundle contents and recipes are observed on NL, whatever the hotel. The hotel localizes names.',
], ['Item and its relations' => $item->execution()] + ($similar instanceof ResultList ? ['Similar items' => $similar->execution()] : []));
page_end();
