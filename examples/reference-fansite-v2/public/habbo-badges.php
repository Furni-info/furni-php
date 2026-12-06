<?php

declare(strict_types=1);

/*
 * A Habbo's badges: /habbo-badges.php?id=…&rarity=rare&sort=rarity
 *
 * Every badge Furni.info has seen them hold, named on this hotel, with its rarity and when
 * Furni.info first saw it (never when it was earned). A badge set that was never collected says so,
 * instead of "no badges".
 */

use Furni\Enums\RarityTier;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;
use Furni\UserBadgeSort;

require __DIR__.'/../bootstrap.php';

$id = input('id', 100) ?? not_found('Which Habbo?', 'This page needs a Habbo id, like ?id=hhnl-….');
$sorts = ['-first_seen_at' => 'Newest first seen', 'first_seen_at' => 'Oldest first seen', 'rarity' => 'Rarest first', 'code' => 'Badge code'];
$sort = input('sort') ?? '-first_seen_at';
$sort = isset($sorts[$sort]) ? $sort : '-first_seen_at';
$rarities = array_column(array_filter(RarityTier::cases(), static fn(RarityTier $t): bool => $t !== RarityTier::Unrecognized), 'value');
$rarity = in_array(input('rarity'), $rarities, true) ? input('rarity') : null;
$cursor = input('cursor', 500);
$filters = array_filter(['id' => $id, 'sort' => $sort === '-first_seen_at' ? null : $sort, 'rarity' => $rarity]);
$hotel = current_hotel();

// [how-this-page-works]
$user = furni_client()->hotel($hotel)->users()->item($id);
try {
    $profile = $user->get();
} catch (NotFoundException) {
    erasure_note_not_found($hotel, $id);
    not_found('No such Habbo', 'Furni.info has no Habbo with that id on '.hotel_name($hotel).'.');
}

// A private profile's list would be refused: it isn't asked for.
$list = null;
if (! $profile->isPrivate()) {
    try {
        $list = $user->badges()->filter(rarity: $rarity)->sortBy(UserBadgeSort::from($sort))->page(limit: 100, cursor: $cursor);
    } catch (InvalidCursorException) {
        header('Location: '.url('/habbo-badges.php', $filters));
        exit;
    } catch (FurniException $e) {
        $list = $e;   // not collected, or unavailable: said in the list's place
    }
}
// [/how-this-page-works]

habbo_subpage_head($profile, 'Badges', $hotel);
?>
<?php if (! $profile->isPrivate()): ?>
<form class="filters" method="get" action="/habbo-badges.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <input type="hidden" name="id" value="<?= e($id) ?>">
  <div class="field">
    <label for="f-sort">Order</label>
    <select id="f-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="f-rarity">Rarity</label>
    <select id="f-rarity" name="rarity">
      <option value="">Any</option>
      <?php foreach ($rarities as $value): ?>
        <option value="<?= e($value) ?>"<?= $value === $rarity ? ' selected' : '' ?>><?= e(ucfirst($value)) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>
<?php endif ?>

<section class="block" aria-labelledby="badges">
  <h2 class="section-title" id="badges"><span>Badges</span><?= $list instanceof \Furni\Results\Page && $list->total !== null ? ' '.e(plural($list->total, 'badge', 'badges')) : ' What they hold' ?></h2>
  <?php if ($list === null): ?>
    <?php problem_box(describe_failure(\Furni\Exceptions\PrivateProfileException::class)) ?>
  <?php else: ?>
    <?php social_list($list) ?>
    <?php if ($list instanceof \Furni\Results\Page): ?>
      <p class="note">“First seen” is when Furni.info first saw the badge on them; Habbo publishes no earn date. A badge they took off stays listed. Rarity comes from the hotel’s official owner count.</p>
    <?php endif ?>
  <?php endif ?>
</section>

<?php if ($list instanceof \Furni\Results\Page) {
    pager($list, '/habbo-badges.php', $filters, $cursor === null);
} ?>

<?php
how_this_page_works(__FILE__, [
    'The profile first, for the name and to skip a private Habbo’s list (it would be refused). Then one page of badges(), filtered and sorted by the API: two requests.',
    'A badge set Furni.info never collected throws DataUnavailableException (badges-not-collected): the page says so, never “no badges”. Only a collected, empty set is “no badges”.',
], array_filter(['Badges page' => $list instanceof \Furni\Results\Page ? $list->execution() : null]));
page_end();
