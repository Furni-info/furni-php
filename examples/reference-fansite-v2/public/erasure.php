<?php

declare(strict_types=1);

/*
 * How this site handles erasure: /erasure.php
 *
 * A Habbo can have their data erased. A site that stores Furni.info data must delete theirs too, promptly
 * and at the latest within 7 days (the terms). This page says what this site keeps, and what its erasure job does.
 */

require __DIR__.'/../bootstrap.php';

// [how-this-page-works]
$store = erasure_store();
$last = $store->lastRun();
$recorded = $store->count();
// [/how-this-page-works]

page_start('How this site handles erasure', '', noindex: true);
?>
<header class="page-head">
  <p class="eyebrow">Privacy</p>
  <h1>How this site handles erasure</h1>
  <p class="lede">A Habbo can have their data erased from Furni.info. A site that <em>stores</em> that data has to delete theirs too: promptly, and at the latest within 7 days. This is what this site keeps, and what it does about it.</p>
</header>

<section class="block" aria-labelledby="keeps">
  <h2 class="section-title" id="keeps"><span>Kept</span> What this site stores about Habbos</h2>
  <ul>
    <li><strong>A cache of API answers</strong> (<code>var/cache</code>, live mode only): a profile, a lookup by name, a friends list that names someone. Each answer is kept for as long as the API says it may be, and no longer.</li>
    <li><strong>Development logs</strong>, if switched on: the request log has no address and no name; a development log of dispatches does have addresses, which carry ids.</li>
    <li><strong>A list of erased ids</strong>: opaque identifiers and the day, with no name and no reason. It is kept on purpose, so an erased Habbo isn’t collected again.</li>
  </ul>
  <p class="note">It does not store profiles, names, pictures or saved pages. The live market ticker keeps market events, which name items and never people. If the server withdraws a batch, the ticker drops what it took from it.</p>
</section>

<section class="block" aria-labelledby="job">
  <h2 class="section-title" id="job"><span>Job</span> What the erasure job does</h2>
  <ol>
    <li>Once a day, <code>php bin/erasures-sync.php</code> asks Furni.info for the erasure notices since the saved position (<code>$client-&gt;erasures()-&gt;sync()</code>).</li>
    <li>For each notice it records the Habbo as erased and deletes every cached answer that names them (their own pages, and a list or room that mentions them) and every log line that does. Doing it twice changes nothing.</li>
    <li>The position is saved after each notice, so a run that stops resumes exactly where it was, and a notice delivered again is harmless.</li>
    <li>If the saved position is older than the thirteen months the server keeps, notices may have been missed. The job then clears every cached answer about people and starts again from the oldest notice the server has.</li>
    <li>Meanwhile, a <strong>guard</strong> keeps this site from serving a cached copy of an erased Habbo, and a page that gets a <strong>404</strong> for a Habbo it had kept something about deletes that too.</li>
  </ol>
  <p class="note">The terms ask for “promptly, and at the latest within 7 days”, so the job is meant to run daily; weekly is the bare minimum. A cron line is in the job’s own header.</p>
</section>

<section class="block" aria-labelledby="status">
  <h2 class="section-title" id="status"><span>Status</span> The last run</h2>
  <?php if ($last === null): ?>
    <p class="avail avail--not-covered" role="status">The job hasn’t run on this site yet.</p>
  <?php else: ?>
    <p>Last run <?= e(gmdate('j M Y, H:i', (int) strtotime($last['at']))) ?> UTC: <?= e(match ($last['result']) {
        'ok' => 'finished',
        'gap' => 'finished after a gap in the notices',
        'interrupted' => 'interrupted, and will resume',
        default => 'unknown',
    }) ?>, <?= e(plural($last['processed'], 'notice', 'notices')) ?> handled. <?= e(plural($recorded, 'Habbo', 'Habbos')) ?> recorded as erased in all.</p>
  <?php endif ?>
</section>

<?php
how_this_page_works(__FILE__, [
    'Nothing on this page asks the API. The erasure job (bin/erasures-sync.php) does, with erasures()->sync(): one request per page of up to 1,000 notices, costing 1 each.',
    'The job records each erased Habbo and purges the cache entries and log lines that name them (src/Erasure). The SDK’s own guard (erasedSubjects:) reads the list so a cached copy is never served.',
], []);
page_end();
