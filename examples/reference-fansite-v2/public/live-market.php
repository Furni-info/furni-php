<?php

declare(strict_types=1);

/*
 * A hotel's live market ticker: /live-market.php?hotel=nl
 *
 * The market_events feed, followed from a saved position: each view runs one poll() (a worker
 * would run the follower's loop instead), applies what is new, and shows the latest events. The
 * feed token is read from the environment only (FURNI_FEED_TOKEN) and is never shown. Furni.info's
 * attribution is printed with the list.
 */

use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\FurniException;
use FurniClubV2\LiveMarket;

require __DIR__.'/../bootstrap.php';

$hotel = current_hotel();
$hotelName = hotel_name($hotel);
$config = site_config();

// [how-this-page-works]
$state = null;
$failure = null;
if (! is_fixture_mode() && $config['feed_token'] === null) {
    $failure = 'no-token';
} else {
    try {
        $state = LiveMarket::poll($hotel);
    } catch (ConfigurationException) {
        $failure = 'no-token';   // a token that isn't one: the SDK says so without showing it
    } catch (FurniException $e) {
        $failure = $e;
    }
}
// [/how-this-page-works]

page_start('Live market · '.$hotelName, 'market', noindex: true);
?>
<header class="page-head">
  <p class="eyebrow">Market · <?= e($hotelName) ?></p>
  <h1>Live market</h1>
  <p class="lede">What Furni.info’s market feed has published for <?= e($hotelName) ?>, newest first. This page looks at the feed when you open it; it doesn’t update by itself.</p>
</header>

<?php market_tabs('live', $hotel) ?>

<section class="block" aria-labelledby="ticker">
  <h2 class="section-title" id="ticker"><span>Ticker</span> Recent changes on <?= e($hotelName) ?></h2>
  <?php if ($failure === 'no-token'): ?>
    <p class="avail avail--not-covered" role="status">This site isn’t set up for the live feed. It needs the app’s feed token in the environment variable FURNI_FEED_TOKEN (never in a config file), and a restart.</p>
  <?php elseif ($failure !== null): ?>
    <?php problem_box(describe_failure($failure)) ?>
  <?php elseif ($state !== null): ?>
    <?php if (str_starts_with((string) $state['notice'], 'unfollowable:')): ?>
      <p class="avail avail--not-covered" role="status">This site can’t read this hotel’s feed: <?= e(live_market_unfollowable_reason(substr((string) $state['notice'], 13))) ?> That says nothing about whether anything changed on the market.</p>
    <?php elseif ($state['notice'] === 'failed'): ?>
      <p class="avail avail--stale" role="status">Couldn’t look at the feed just now, so this is what the page saw earlier, not the latest. That says nothing about whether anything changed.</p>
    <?php endif ?>
    <?php if ($state['recovered'] > 0): ?>
      <p class="avail avail--partial" role="status">This page caught up on <?= e(plural($state['recovered'], 'event', 'events')) ?> it missed, from Furni.info’s log.</p>
    <?php endif ?>
    <?php if ($state['events'] === [] && $state['notice'] !== null): ?>
      <?php // nothing to show, and the notice above says why: never "nothing published"?>
    <?php elseif ($state['events'] === []): ?>
      <p class="avail avail--empty" role="status">Nothing has been published on this hotel’s feed since this page was first opened<?= $state['since'] !== null ? ' ('.e(gmdate('j M Y, H:i', (int) strtotime($state['since']))).' UTC)' : '' ?>. That says nothing about whether the market is quiet.</p>
    <?php else: ?>
      <ul class="rows" data-live-market>
        <?php foreach ($state['events'] as $event): ?><?= live_market_row($event) ?><?php endforeach ?>
      </ul>
    <?php endif ?>
    <p class="note">
      <?php if ($state['publishedAt'] !== null): ?>Latest batch published <?= e(gmdate('j M, H:i', (int) strtotime($state['publishedAt']))) ?> UTC. <?php endif ?>
      <?php if ($state['next'] !== null): ?>The feed asks to be looked at again in about <?= e(plural($state['next'], 'second', 'seconds')) ?>. <?php endif ?>
      <a href="<?= e(url('/live-market.php', [], $hotel)) ?>">Look again</a>
    </p>
    <p class="note"><?= e(market_log_note()) ?> <a href="<?= e(url('/market-log.php', [], $hotel)) ?>">The full log →</a></p>
  <?php endif ?>
  <p class="note attribution"><?= feed_attribution_html($state['attribution'] ?? null) ?></p>
</section>

<?php
how_this_page_works(__FILE__, [
    'The market_events feed is followed with market()->events()->follow(): a head that points at immutable batches, fetched with ETag and 304, in order. A web page can’t block, so each view runs one poll() from the saved checkpoint and saves the new one; a worker would iterate the follower instead.',
    'Events apply by (id, revision): a batch delivered twice changes nothing, a correction replaces an older revision, a retraction removes one. The first view starts at the latest batch, so the page only shows what happened after it was first opened.',
    'The feed token comes from the environment and is the app’s usage record: it never appears on a page, in a log or in this code listing.',
    'Furni.info’s attribution is shown with the list, as its terms ask.',
], []);
page_end();
