<?php

declare(strict_types=1);

/*
 * The badge catalogue on this hotel: /badges.php?q=login&rarity=rare&sort=official_owners
 *
 * Every badge Furni.info knows, with this hotel's counts: Habbo's own count (as of its own check)
 * and the count among Habbos Furni.info has fully collected, never merged into one number.
 */

use Furni\Data\Badges\BadgeSummary;
use Furni\Enums\RarityTier;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\InvalidCursorException;
use Furni\HotelBadgeSort;

require __DIR__.'/../bootstrap.php';

// An unprefixed count sort goes fewest first (nulls last), so official_owners is the
// rarest first; first_seen goes earliest first. The SDK offers no descending count sort yet.
$sorts = ['name' => 'Name', 'code' => 'Code', 'official_owners' => 'Rarest first (Habbo’s count)', 'first_seen' => 'Known longest first'];
$rarities = array_values(array_filter(RarityTier::cases(), static fn(RarityTier $t): bool => $t !== RarityTier::Unrecognized));
$q = input('q', 60);
$achievement = ['1' => true, '0' => false][input('achievement') ?? ''] ?? null;
$rarity = RarityTier::tryFrom(input('rarity') ?? '');
$rarity = $rarity === RarityTier::Unrecognized ? null : $rarity;
$sort = input('sort') ?? 'name';
$sort = isset($sorts[$sort]) ? $sort : 'name';
$cursor = input('cursor', 500);
$filters = array_filter(['q' => $q, 'achievement' => $achievement === null ? null : ($achievement ? '1' : '0'), 'rarity' => $rarity?->value, 'sort' => $sort === 'name' ? null : $sort], static fn(?string $v): bool => $v !== null && $v !== '');
$hotel = current_hotel();

// [how-this-page-works]
$query = furni_client()->hotel($hotel)->badges()
    ->filter(q: $q, achievement: $achievement, rarity: $rarity)
    ->sortBy(HotelBadgeSort::from($sort));
try {
    $badges = $query->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/badges.php', $filters));
    exit;
}
// With a text of two characters or more, the ranked best matches come first: a fuzzy search over every
// hotel's badge names and the code (one request, cost 1), which the filter below can't do. It is a sample,
// not the list: the filtered list stays underneath. Only on the first page: a later page is the list's.
$best = null;
if ($q !== null && mb_strlen($q) >= 2 && $cursor === null) {
    try {
        $best = furni_client()->hotel($hotel)->badges()->search($q)->take(6)->list();
    } catch (FurniException $e) {
        $best = $e;
    }
}
// [/how-this-page-works]

page_start('Badges on '.hotel_name($hotel), 'badges');
?>
<header class="page-head">
  <p class="eyebrow">Badges · <?= e(hotel_name($hotel)) ?></p>
  <h1>Badges</h1>
  <p class="lede">Every badge Furni.info knows, with two counts for <?= e(hotel_name($hotel)) ?> that are never added together: Habbo’s own count, and how many of the Habbos whose badges Furni.info has fully collected hold it.</p>
</header>

<form class="filters" method="get" action="/badges.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <div class="field field--grow">
    <label for="b-q">Name or code</label>
    <input id="b-q" name="q" type="search" maxlength="60" value="<?= e($q ?? '') ?>" autocomplete="off">
  </div>
  <div class="field">
    <label for="b-rarity">Rarity</label>
    <select id="b-rarity" name="rarity">
      <option value="">Any</option>
      <?php foreach ($rarities as $option): ?>
        <option value="<?= e($option->value) ?>"<?= $option === $rarity ? ' selected' : '' ?>><?= e(ucfirst((string) rarity_label($option))) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="b-achievement">Kind</label>
    <select id="b-achievement" name="achievement">
      <?php foreach (['' => 'Any', '1' => 'Achievement badges', '0' => 'Other badges'] as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= ($achievement === null ? '' : ($achievement ? '1' : '0')) === (string) $value ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="b-sort">Order</label>
    <select id="b-sort" name="sort">
      <?php foreach ($sorts as $value => $text): ?>
        <option value="<?= e($value) ?>"<?= $value === $sort ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<?php if ($best instanceof Furni\Results\ResultList && ! $best->isEmpty()): ?>
  <section class="block" aria-labelledby="best">
    <h2 class="section-title" id="best"><span>Best matches</span> for “<?= e($q) ?>”</h2>
    <ol class="rows">
      <?php foreach ($best as $hit): ?>
        <?php if ($hit instanceof Furni\Data\Badges\BadgeSearchHit): ?><?= badge_search_row($hit) ?><?php endif ?>
      <?php endforeach ?>
    </ol>
    <p class="note">Ranked by how closely the code or a badge name on any hotel matches, in the order Furni.info gives. The filtered list follows.</p>
  </section>
<?php elseif ($best instanceof FurniException): ?>
  <p class="avail avail--unavailable" role="status">The best-match search didn’t answer; the filtered list below still works.</p>
<?php endif ?>

<section class="block" aria-labelledby="badges">
  <h2 class="section-title" id="badges"><span>Badges</span><?= $badges->total !== null ? ' '.e(plural($badges->total, 'badge', 'badges')) : '' ?></h2>
  <?php stats_boxes($badges->meta()->availability, hotel_name($hotel)) ?>
  <?php if (! $badges->isEmpty()): ?>
    <ul class="rows">
      <?php foreach ($badges as $badge): ?>
        <?php if ($badge instanceof BadgeSummary): ?><?= badge_summary_row($badge) ?><?php endif ?>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
  <?php /* 07 /badges meta: official counts are "rechecked every 7–30 days: weekly while the badge is still being earned, monthly otherwise". */ ?>
  <p class="note">Habbo’s count is Habbo’s own number, checked badge by badge every week or month. The other count is only of the Habbos whose whole badge set Furni.info has collected: a part of the hotel. <?= e(badge_art_note($badges->meta()->availability)) ?></p>
</section>

<?php pager($badges, '/badges.php', $filters, $cursor === null) ?>

<?php
how_this_page_works(__FILE__, [
    'One request (cost 2): hotel($hotel)->badges()->filter(…)->sortBy(…)->page(). On a hotel the list carries each badge’s facet: Habbo’s count with its own freshness, rarity, and the observed counts.',
    'The rarity filter and the count sorts exist only on a hotel’s badges(), never on the global list: the SDK types them that way.',
    'A text of two characters or more also asks badges()->search($q)->take(6)->list(): ranked best matches across every hotel’s names and the code, one request. It never replaces the list.',
    'The two counts are different things and are never added or compared as one: Habbo’s count can be weeks old; the observed count covers only fully collected Habbos.',
], ['Badges page' => $badges->execution()] + ($best instanceof Furni\Results\ResultList ? ['Best matches' => $best->execution()] : []));
page_end();
