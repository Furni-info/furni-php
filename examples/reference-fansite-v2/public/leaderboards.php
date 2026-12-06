<?php

declare(strict_types=1);

/*
 * The hotel's leaderboards: /leaderboards.php?board=badge-collectors (and &part=hr on clothing)
 *
 * Six boards, each ranking only what Furni.info has collected or discovered, and each saying so: a
 * top rank is "highest among those", never "the hotel's top". Every entry says when its own value
 * was observed.
 */

use Furni\Board;
use Furni\Data\Insights\LeaderboardEntry;
use Furni\Exceptions\InvalidCursorException;

require __DIR__.'/../bootstrap.php';

$board = Board::tryFrom(input('board') ?? '') ?? Board::BadgeCollectors;
$part = $board === Board::MostWornClothing ? input('part', 4) : null;
$part = isset(CLOTHING_PARTS[$part ?? '']) ? $part : null;
$cursor = input('cursor', 500);
$filters = array_filter(['board' => $board->value, 'part' => $part], static fn(?string $v): bool => $v !== null);
$hotel = current_hotel();
$hotelName = hotel_name($hotel);

// [how-this-page-works]
$boards = furni_client()->hotel($hotel)->leaderboards();
$query = $board === Board::MostWornClothing ? $boards->mostWornClothing(part: $part) : $boards->get($board);
try {
    $entries = $query->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/leaderboards.php', $filters));
    exit;
}
// [/how-this-page-works]

$words = board_words($board, $hotelName);
$method = $entries->meta()->method;
$population = board_population($entries->meta()->population, $board);
page_start($words['title'].' · Leaderboards', 'hotel', noindex: true);
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('/hotel.php')) ?>"><?= e($hotelName) ?></a> / <span>Leaderboards</span></nav>

<header class="page-head">
  <p class="eyebrow">Leaderboards · <?= e($hotelName) ?></p>
  <h1><?= e($words['title']) ?></h1>
  <p class="lede">Ranked <?= e($words['among']) ?>.<?= $population !== null ? ' '.e($population) : '' ?></p>
</header>

<nav class="tabs" aria-label="Boards">
  <?php foreach (Board::cases() as $option): ?>
    <a href="<?= e(url('/leaderboards.php', ['board' => $option->value])) ?>"<?= $option === $board ? ' aria-current="page"' : '' ?>><?= e(board_words($option, $hotelName)['tab']) ?></a>
  <?php endforeach ?>
</nav>

<?php if ($board === Board::MostWornClothing): ?>
  <form class="filters" method="get" action="/leaderboards.php">
    <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
    <input type="hidden" name="board" value="<?= e($board->value) ?>">
    <div class="field">
      <label for="l-part">Body part</label>
      <select id="l-part" name="part">
        <option value="">All</option>
        <?php foreach (CLOTHING_PARTS as $code => $text): ?>
          <option value="<?= e($code) ?>"<?= $code === $part ? ' selected' : '' ?>><?= e($text) ?></option>
        <?php endforeach ?>
      </select>
    </div>
    <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
  </form>
<?php endif ?>

<section class="block" aria-labelledby="board">
  <h2 class="section-title" id="board"><span>Board</span> <?= e($words['tab']) ?><?= $part !== null ? ' · '.e(CLOTHING_PARTS[$part]) : '' ?></h2>
  <?php stats_boxes($entries->meta()->availability, $hotelName) ?>
  <?php if (! $entries->isEmpty()): ?>
    <ul class="rows">
      <?php foreach ($entries as $entry): ?>
        <?php if ($entry instanceof LeaderboardEntry): ?><?= board_row($entry) ?><?php endif ?>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
  <?php /* leaderboards.md (2026.11): top 200 per board, rebuilt hourly; a Habbo who turned private since is left out, and ranks aren't renumbered until the next build. */ ?>
  <p class="note">
    The top 200, rebuilt every hour. Each entry’s date is when its own number was observed, not when the board was built.
    <?php if ($board === Board::BadgeCollectors || $board === Board::Levels): ?>
      Only public profiles are shown: a Habbo who went private since the last build is left out, so a rank can be missing until the next one.
    <?php endif ?>
    <?php if ($method !== null): ?>
      Method: <?= $method->url !== null ? '<a href="'.e($method->url).'" rel="noopener">'.e($method->name).'</a>' : e($method->name) ?>, version <?= e($method->version) ?>.
    <?php endif ?>
  </p>
</section>

<?php pager($entries, '/leaderboards.php', $filters, $cursor === null) ?>

<?php
how_this_page_works(__FILE__, [
    'One request (cost 2): hotel($hotel)->leaderboards()->get(Board::…)->page(), or mostWornClothing(part:) for the one board with a part filter.',
    'Every board ranks a subset, and meta()->population names it: badge collectors and levels rank only fully collected Habbos; rooms and groups are the ones Furni.info has discovered; clothing counts tracked Habbos. So “#1” means “highest among those”.',
    'Each entry’s asOf is when its own value was observed; the board itself is rebuilt hourly.',
    'An empty board is known empty (board-empty). Pages that name Habbos are marked noindex.',
], ['Leaderboard page' => $entries->execution()]);
page_end();
