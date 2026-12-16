<?php

declare(strict_types=1);

/*
 * A hotel's market log: /market-log.php?kind=prices&cn=throne&from=2026-09-10&to=2026-09-17
 *
 * What changed on the market, newest first, as Furni.info's log has it: prices, offer counts and
 * limited-edition listings. Every change is a window, never a moment, and an offer that left the
 * book is never called sold. On the first page, an opt-in "Check for newer changes" asks the log for
 * anything since the newest change shown (market-log-delta.php).
 */

use Furni\Data\Market\MarketEvent;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\InvalidCursorException;
use Furni\Exceptions\NotFoundException;
use Furni\Query\Events\EventWatch;
use Furni\Results\Market\Watermark;
use Furni\Results\Page;

require __DIR__.'/../bootstrap.php';

$kind = input('kind') ?? '';
$kind = isset(MARKET_LOG_KINDS[$kind]) ? $kind : null;
$cn = input('cn', 100);
$cn = $cn !== null && preg_match('~^[\w*.\-]{1,100}$~', $cn) ? $cn : null;
$from = log_day(input('from', 10));
$to = log_day(input('to', 10));
$cursor = input('cursor', 500);
$filters = array_filter(['kind' => $kind, 'cn' => $cn, 'from' => $from?->format('Y-m-d'), 'to' => $to?->format('Y-m-d')], static fn(?string $v): bool => $v !== null);
$hotel = current_hotel();
$hotelName = hotel_name($hotel);

// [how-this-page-works]
$query = furni_client()->hotel($hotel)->market()->events()->filter(classname: $cn);
if ($kind !== null) {
    $query = $query->types(...MARKET_LOG_KINDS[$kind]['types']);
}
if ($from !== null || $to !== null) {
    $query = $query->between($from, $to?->modify('+1 day'));   // "to" is a whole day
}
try {
    $log = $query->page(limit: 50, cursor: $cursor);
} catch (InvalidCursorException) {
    header('Location: '.url('/market-log.php', $filters));
    exit;
} catch (DataUnavailableException $e) {
    $log = $e;   // no log kept for this hotel: said in the list's place
} catch (NotFoundException $e) {
    $log = $e;   // this deployment doesn't serve the log at all: said as such, never as a missing item
    http_response_code(503);
}
// The refresh starts from the newest change shown, held back by the log's settling window, exactly
// as watch() would (Z10): the overlap repeats the last two minutes, and the page skips what it has.
$first = $log instanceof Page ? $log->first() : null;
$watermark = $first instanceof MarketEvent && $cursor === null && $to === null
    ? Watermark::after($first->timing->detectedAt, EventWatch::SETTLING_SECONDS)
    : null;
// [/how-this-page-works]

page_start('Market log · '.$hotelName, 'market');
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e($hotelName) ?></p>
  <h1>Market log</h1>
  <p class="lede">What changed on <?= e($hotelName) ?>’s market, newest first, as Furni.info’s log has it: prices, offer counts and limited-edition listings.</p>
</header>

<?php market_tabs('log', $hotel) ?>

<form class="filters" method="get" action="/market-log.php">
  <input type="hidden" name="hotel" value="<?= e($hotel->value) ?>">
  <div class="field">
    <label for="l-kind">Kind of change</label>
    <select id="l-kind" name="kind">
      <option value="">All</option>
      <?php foreach (MARKET_LOG_KINDS as $value => ['label' => $text]): ?>
        <option value="<?= e($value) ?>"<?= $value === $kind ? ' selected' : '' ?>><?= e($text) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field field--grow">
    <label for="l-cn">Classname</label>
    <input id="l-cn" name="cn" type="search" maxlength="100" value="<?= e($cn ?? '') ?>" autocomplete="off" placeholder="throne">
  </div>
  <div class="field">
    <label for="l-from">From</label>
    <input id="l-from" name="from" type="date" value="<?= e($from?->format('Y-m-d') ?? '') ?>">
  </div>
  <div class="field">
    <label for="l-to">To</label>
    <input id="l-to" name="to" type="date" value="<?= e($to?->format('Y-m-d') ?? '') ?>">
  </div>
  <div class="filters__actions"><button class="button button--primary" type="submit">Show</button></div>
</form>

<section class="block" aria-labelledby="log">
  <h2 class="section-title" id="log"><span>Changes</span> Newest first</h2>
  <?php if ($log instanceof NotFoundException): ?>
    <?php problem_box(market_log_not_served()) ?>
  <?php elseif ($log instanceof DataUnavailableException): ?>
    <?php if ($log->availability() !== null): ?><?php availability_boxes($log->availability()) ?><?php endif ?>
  <?php else: ?>
    <?php availability_boxes($log->meta()->availability) ?>
    <?php if ($watermark !== null): ?>
      <div class="live" data-market-log data-watermark="<?= e($watermark->toString()) ?>" data-query="<?= e(http_build_query(array_filter(['hotel' => $hotel->value, 'kind' => $kind, 'cn' => $cn], static fn(?string $v): bool => $v !== null))) ?>" hidden>
        <button class="button" type="button" data-market-log-check>Check for newer changes</button>
        <span class="muted" data-market-log-status role="status"></span>
      </div>
    <?php endif ?>
    <ul class="rows" data-market-log-rows>
      <?php foreach ($log as $event): ?>
        <?php if ($event instanceof MarketEvent): ?><?= market_event_row($event) ?><?php endif ?>
      <?php endforeach ?>
    </ul>
    <?php $coverage = $log->meta()->coverage ?>
    <p class="note">
      <?= e(market_log_note()) ?>
      <?php if ($coverage?->note !== null): ?>Furni.info’s note on what the log holds: “<?= e($coverage->note) ?>”<?php endif ?>
    </p>
  <?php endif ?>
</section>

<?php if ($log instanceof Page) {
    pager($log, '/market-log.php', $filters, $cursor === null);
} ?>

<script src="/assets/market-log.js" defer></script>
<?php
how_this_page_works(__FILE__, [
    'One request (cost 2): hotel($hotel)->market()->events() with filter(classname:), types(…) and between(…), then page(). The log is per hotel; a hotel without one throws DataUnavailableException, said as “not collected here”. A deployment that doesn’t serve the log at all answers 404: said as “not available on this deployment yet”, never as a missing item.',
    'Every change carries a window (timing->earliest and latest), shown as “between … and …”: item changes can surface up to six hours late, listings within a sweep or two. An offer that left the book may have sold, expired or been withdrawn.',
    '“Check for newer changes” is opt-in: market-log-delta.php calls watch($watermark)->poll() from the newest change shown minus the 120-second settling window, so the overlap repeats recent changes and the page skips those it already shows, by id.',
], $log instanceof Page ? ['Market log page' => $log->execution()] : []);
page_end();
