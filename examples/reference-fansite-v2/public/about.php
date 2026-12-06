<?php

declare(strict_types=1);

/*
 * About this site. No API requests.
 */

require __DIR__.'/../bootstrap.php';

page_start('About Furni Club');
?>
<header class="page-head">
  <p class="eyebrow">About</p>
  <h1>A small fansite with curious intentions</h1>
  <p class="lede">Furni Club is for people who like to look closely at Habbo furni: what a piece is called on every hotel, what it’s crafted from, and which room bundles it came in.</p>
</header>

<div class="prose">
  <h2>Where the data comes from</h2>
  <p>Everything about furni, bundles and crafting comes from <a href="https://furni.info">Furni.info</a>, through its official PHP SDK. Furni.info <em>observes</em> Habbo: dates are when it first saw something, and “in the shop” means it was in the last catalogue Furni.info looked at (on Habbo.nl).</p>

  <h2>Live data and preview mode</h2>
  <?php if (is_fixture_mode()): ?>
    <p><strong>You’re in preview mode.</strong> The site runs on a small <em>sample</em> dataset so it works offline. The furni are real, but the names, prices, counts, bundles and dates are made up.</p>
  <?php else: ?>
    <p>This site shows <strong>live data</strong> from Furni.info. If Furni.info can’t be reached, the site says so. It never swaps in sample data.</p>
  <?php endif ?>

  <h2>Pictures</h2>
  <p>Furni pictures are drawn by Furni.info’s <em>experimental</em> lab renderer, a preview of a feature that isn’t part of the stable API yet. If one is missing you’ll see a placeholder. Habbo, its furni and their artwork are © Sulake. Furni Club isn’t affiliated with or endorsed by Sulake.</p>

  <h2>For developers</h2>
  <p>Each page is one PHP file in <code>public/</code> that reads its input, asks the SDK, and renders HTML. Open <strong>How this page works</strong> at the bottom of a page to see the code that ran, and what it cost.</p>
</div>
<?php
page_end();
