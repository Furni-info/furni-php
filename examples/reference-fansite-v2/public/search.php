<?php

declare(strict_types=1);

/*
 * Search Habbos, groups or rooms by name: /search.php?q=tallow&in=habbos
 *
 * One family per search, ranked by Furni.info and shown in that order. A search covers only what
 * Furni.info holds, so "no match" is never "doesn't exist".
 */

use Furni\Enums\GroupType;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Results\ResultList;

require __DIR__.'/../bootstrap.php';

$in = input('in') ?? 'habbos';
$in = isset(SEARCH_FAMILIES[$in]) ? $in : 'habbos';
$q = input('q', 120);
$withFormerNames = input('former') !== '0';
$types = array_values(array_filter(GroupType::cases(), static fn(GroupType $t): bool => $t !== GroupType::Unrecognized));
$type = GroupType::tryFrom(input('type') ?? '');
$type = $type === GroupType::Unrecognized ? null : $type;
$category = input('category', 60);
$hotel = current_hotel();
$problem = $q === null ? null : search_term_problem($q, $in);

// [how-this-page-works]
// The site checks q's length itself (02/03: 2–30 for Habbos, 2–60 otherwise) before spending a request.
$hits = null;
if ($q !== null && $problem === null) {
    $hotelContext = furni_client()->hotel($hotel);
    $search = match ($in) {
        'habbos' => $hotelContext->users()->search($q)->filter(formerNames: $withFormerNames ? null : false),
        'groups' => $hotelContext->groups()->search($q)->filter(type: $type),
        default => $hotelContext->rooms()->search($q)->filter(category: $category),
    };
    try {
        $hits = $search->take(25)->list();
    } catch (InvalidParameterException $e) {
        // The server's own bound, should it differ from the site's.
        $problem = 'Furni.info didn’t accept that search'.($e->param() === 'q' ? ': check its length.' : '.');
    } catch (DataUnavailableException $e) {
        $hits = $e;
    }
}
// [/how-this-page-works]

page_start($q === null ? 'Search' : 'Search for “'.$q.'”', 'habbos', noindex: true);
?>
<header class="page-head">
  <p class="eyebrow">Search · <?= e(hotel_name($hotel)) ?></p>
  <h1>Find a Habbo, a group or a room</h1>
  <p class="lede">By name, among what Furni.info holds on <?= e(hotel_name($hotel)) ?>: not everyone and everything on the hotel.</p>
</header>

<nav class="tabs" aria-label="Search in">
  <?php foreach (SEARCH_FAMILIES as $key => ['label' => $label]): ?>
    <a href="<?= e(url('/search.php', array_filter(['in' => $key, 'q' => $q]))) ?>"<?= $key === $in ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach ?>
</nav>

<form class="filters" method="get" action="/search.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <input type="hidden" name="in" value="<?= e($in) ?>">
  <div class="field field--grow">
    <label for="s-q"><?= e(SEARCH_FAMILIES[$in]['label']) ?> named</label>
    <input id="s-q" name="q" type="search" minlength="2" maxlength="<?= e(SEARCH_FAMILIES[$in]['max']) ?>" required value="<?= e($q ?? '') ?>" autocomplete="off" spellcheck="false">
  </div>
  <?php if ($in === 'habbos'): ?>
    <label class="check"><input type="checkbox" name="former" value="0"<?= $withFormerNames ? '' : ' checked' ?>> Current names only</label>
  <?php elseif ($in === 'groups'): ?>
    <div class="field">
      <label for="s-type">Type</label>
      <select id="s-type" name="type">
        <option value="">Any</option>
        <?php foreach ($types as $option): ?>
          <option value="<?= e($option->value) ?>"<?= $option === $type ? ' selected' : '' ?>><?= e(ucfirst($option->value)) ?></option>
        <?php endforeach ?>
      </select>
    </div>
  <?php else: ?>
    <div class="field">
      <label for="s-category">Category (exact)</label>
      <input id="s-category" name="category" type="text" maxlength="60" value="<?= e($category ?? '') ?>">
    </div>
  <?php endif ?>
  <div class="filters__actions"><button class="button button--primary" type="submit">Search</button></div>
</form>

<?php if ($problem !== null): ?>
  <p class="notice" role="status"><?= e($problem) ?></p>
<?php elseif ($hits instanceof DataUnavailableException && $hits->availability() !== null): ?>
  <?php social_boxes($hits->availability()) ?>
<?php elseif ($hits instanceof ResultList): ?>
  <section class="block" aria-labelledby="hits">
    <h2 class="section-title" id="hits"><span><?= e(SEARCH_FAMILIES[$in]['label']) ?></span> Best matches first</h2>
    <?php foreach (search_notes($hits->meta()->availability, $in) as $note): ?>
      <p class="avail avail--<?= e($note['kind']) ?>" role="status"><?= e($note['text']) ?></p>
    <?php endforeach ?>
    <?php if ($hits->isEmpty() && $in === 'habbos' && $q !== null): ?>
      <p><a class="button button--ghost" href="<?= e(url('/habbo.php', ['name' => $q])) ?>">Try the exact name “<?= e($q) ?>” →</a> <span class="muted">Habbo may know them even when Furni.info doesn’t.</span></p>
    <?php endif ?>
    <?php if (! $hits->isEmpty()): ?>
      <ol class="rows">
        <?php foreach ($hits as $hit): ?>
          <?= social_row($hit) ?>
        <?php endforeach ?>
      </ol>
    <?php endif ?>
    <p class="note"><?= e(search_scope($hits->meta(), $in)) ?></p>
  </section>
<?php endif ?>

<?php
how_this_page_works(__FILE__, [
    'One request (cost 2): users(), groups() or rooms() ->search($q)->filter(…)->take(25)->list(). The answer is one ranked list, at most 25, with no pages.',
    'The order is the server’s and the page keeps it: for Habbos, recently active first, then the closest names, so an idle exact match can sit below an active near-miss. No score is shown.',
    'The site checks the length of q against the contract before asking; the server’s own refusal (InvalidParameterException on q) is still handled.',
    'No match is known_empty: among what Furni.info holds, nothing matched. It is never “doesn’t exist”, and for a Habbo the exact-name lookup can still ask Habbo itself.',
], $hits instanceof ResultList ? ['Search' => $hits->execution()] : []);
page_end();
