<?php

declare(strict_types=1);

/*
 * The shop's offers: /shop-offers.php?currency=diamonds&limited=1&sort=credits
 *
 * What the in-game catalogue offered when Furni.info last observed it, filtered and sorted by the
 * API. "Is it in the shop, and at what price", as of that observation: never "right now".
 */

use Furni\Enums\ShopCurrency;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Results\Page;
use Furni\ShopOfferSort;

require __DIR__.'/../bootstrap.php';

$currencies = ['credits' => 'Credits only', 'diamonds' => 'Diamonds', 'duckets' => 'Duckets', 'other' => 'Seasonal points'];
$sorts = ['page' => 'Catalogue order', 'credits' => 'Cheapest first', '-credits' => 'Dearest first', 'name' => 'Name, A–Z'];
$classname = input('cn', 100);
$currency = input('currency');
$currency = isset($currencies[$currency ?? '']) ? $currency : null;
$club = filter_var(input('club', 2), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9]]);
$club = $club === false ? null : $club;
$limited = ['1' => true, '0' => false][input('limited') ?? ''] ?? null;
$pageId = filter_var(input('page', 12), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$pageId = $pageId === false ? null : $pageId;
$sort = input('sort') ?? 'page';
$sort = isset($sorts[$sort]) ? $sort : 'page';
$cursor = input('cursor', 500);
$filters = array_filter(['cn' => $classname, 'currency' => $currency, 'club' => $club === null ? null : (string) $club, 'limited' => $limited === null ? null : ($limited ? '1' : '0'), 'page' => $pageId === null ? null : (string) $pageId, 'sort' => $sort === 'page' ? null : $sort], static fn(?string $v): bool => $v !== null && $v !== '');
$hotel = current_hotel();

// [how-this-page-works]
$query = furni_client()->hotel($hotel)->shop()->offers()
    ->filter(classname: $classname, currency: $currency === null ? null : ShopCurrency::from($currency), club: $club, limited: $limited, pageId: $pageId)
    ->sortBy(ShopOfferSort::from($sort));
try {
    $offers = $query->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/shop-offers.php', $filters));
    exit;
} catch (FurniException $e) {
    $offers = $e;   // not covered here, or unavailable: said in the list's place
}
// [/how-this-page-works]

shop_head('Offers', 'offers', $hotel);
?>
<form class="filters" method="get" action="/shop-offers.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <?php if ($pageId !== null): ?><input type="hidden" name="page" value="<?= e($pageId) ?>"><?php endif ?>
  <div class="field">
    <label for="o-cn">Classname</label>
    <input id="o-cn" name="cn" type="text" maxlength="100" value="<?= e($classname ?? '') ?>" spellcheck="false">
  </div>
  <div class="field">
    <label for="o-currency">Paid with</label>
    <select id="o-currency" name="currency">
      <option value="">Anything</option>
      <?php foreach ($currencies as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $currency ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="o-club">Club level up to</label>
    <select id="o-club" name="club">
      <option value="">Any</option>
      <?php foreach ([0 => 'None needed', 1 => '1', 2 => '2'] as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $club ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="o-limited">Limited</label>
    <select id="o-limited" name="limited">
      <?php foreach (['' => 'Either', '1' => 'Limited only', '0' => 'Not limited'] as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= ($limited === null ? '' : ($limited ? '1' : '0')) === (string) $value ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="o-sort">Order</label>
    <select id="o-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<section class="block" aria-labelledby="offers">
  <h2 class="section-title" id="offers"><span>Offers</span><?= $pageId !== null ? ' On page '.e($pageId) : ' In the catalogue' ?></h2>
  <?php if ($offers instanceof FurniException): ?>
    <?php shop_unavailable($offers, '/shop-offers.php', $filters) ?>
  <?php elseif ($offers instanceof Page): ?>
    <?php shop_boxes($offers->meta()->availability) ?>
    <?php if (! $offers->isEmpty()): ?>
      <ul class="rows">
        <?php foreach ($offers as $offer): ?>
          <?php if ($offer instanceof Furni\Data\Shop\ShopOffer): ?><?= shop_offer_row($offer) ?><?php endif ?>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <p class="note"><?= shop_when($offers->meta()) ?> Prices are those in <?= e(hotel_name(SHOP_HOTEL)) ?>’s catalogue; other hotels’ may differ.</p>
  <?php endif ?>
</section>

<?php if ($offers instanceof Page) {
    pager($offers, '/shop-offers.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'One request: shop()->offers()->filter(…)->sortBy(…)->page(). The API filters and sorts; unknown values are never sent.',
    'Everything is as of the last observation, every six hours: an offer that came and went in between is never seen, and nothing here says “now”.',
    'A price shows only what the catalogue publishes: no points is never “0 diamonds”, and points in a currency the API doesn’t name stay unnamed.',
    'Only Habbo.nl’s shop is observed: on another hotel the answer is not covered (DataUnavailableException), said as such, with a link to the same list on Habbo.nl.',
], $offers instanceof Page ? ['Offers page' => $offers->execution()] : []);
page_end();
