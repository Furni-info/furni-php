<?php

declare(strict_types=1);

/*
 * Publishable keys: /embed.php?cn=throne&hotel=nl
 *
 * A furni price card whose browser code asks the Furni.info API directly, with a publishable key
 * (pk_...). The key comes from FURNI_PUBLISHABLE_KEY and is put in the page only if it really is a
 * publishable one; a secret key never reaches a browser.
 */

require __DIR__.'/../bootstrap.php';

$config = site_config();
$hotel = current_hotel();
$cn = input('cn', 100);
$cn = $cn !== null && preg_match('~^[\w.\-]{1,100}$~', $cn) === 1 ? $cn : 'throne';

// [how-this-page-works]
// Fixture mode talks to a stand-in API on this site, with two sample keys (?key=elsewhere shows the
// refusal); live mode talks to the API itself, with the key from the environment.
if (is_fixture_mode()) {
    $key = input('key') === 'elsewhere' ? 'pk_fixture_elsewhere' : 'pk_fixture_allowed';
    $decision = embed_key_decision($key);
    $base = '/embed-api.php';
} else {
    $decision = embed_key_decision($config['publishable_key']);
    $base = $config['base_url'];
}
// [/how-this-page-works]

page_start('Publishable keys', 'furni', noindex: true);
?>
<header class="page-head">
  <p class="eyebrow">Keys</p>
  <h1>A price card in the browser</h1>
  <p class="lede">This card is drawn by JavaScript in your browser, which asks the Furni.info API directly. That is only safe with a <strong>publishable</strong> key.</p>
</header>

<section class="block" aria-labelledby="card">
  <h2 class="section-title" id="card"><span>The card</span> <?= e($cn) ?> on <?= e(hotel_name($hotel)) ?></h2>
  <?php if ($decision['state'] === 'ok' && $decision['key'] !== null): ?>
    <div class="embed-card" data-embed-card data-base="<?= e($base) ?>" data-key="<?= e($decision['key']) ?>" data-cn="<?= e($cn) ?>" data-hotel="<?= e($hotel->value) ?>" data-state="loading">
      <p data-embed-out role="status">Asking the API from your browser…</p>
    </div>
    <p class="note" data-embed-limits></p>
    <noscript><p class="note">This card needs JavaScript: the point is that the browser, not this server, asks.</p></noscript>
    <script src="/assets/embed.js" defer></script>
    <?php if (is_fixture_mode()): ?>
      <p class="note">Sample mode: the “API” is a stand-in on this site with two sample keys. <a href="<?= e(url('/embed.php', ['cn' => $cn, 'key' => 'elsewhere'])) ?>">Try a key that isn’t allowed from here</a> · <a href="<?= e(url('/embed.php', ['cn' => $cn])) ?>">the allowed one</a>.</p>
    <?php endif ?>
  <?php elseif ($decision['state'] === 'not-publishable'): ?>
    <p class="avail avail--not-covered" role="status">The configured key isn’t a publishable key (it doesn’t start with <code>pk_</code>), so it is not put in this page. Only a publishable key ever is.</p>
  <?php else: ?>
    <p class="avail avail--not-covered" role="status">No publishable key is set. Put one in the environment variable FURNI_PUBLISHABLE_KEY (with this site’s address, such as <code>http://localhost:8090</code>, in its allowed origins) and restart the server to see the card.</p>
  <?php endif ?>
</section>

<section class="block" aria-labelledby="origins">
  <h2 class="section-title" id="origins"><span>Origins</span> Who may use the key</h2>
  <p>A publishable key has an <strong>allow-list of origins</strong>. Your browser tells the API which site the request comes from, and the API refuses (<code>403 forbidden-origin</code>) a key used from a site that isn’t on the list. That stops someone else’s website borrowing your key.</p>
  <p class="note">The list is checked by browsers. It is not a security wall: anyone who can build a request by hand can set an <code>Origin</code> header. That is why a publishable key can only read, and has its own, lower limits.</p>
</section>

<section class="block" aria-labelledby="budget">
  <h2 class="section-title" id="budget"><span>Limits</span> A smaller budget</h2>
  <p>A publishable key has <strong>its own, lower limits</strong> than a secret key, because it is public. The card above asks the API (<code>/meta/quota</code>, which costs nothing) what this key’s limits are, and says so under the card, so the numbers are the API’s and never typed into this page.</p>
</section>

<section class="block" aria-labelledby="secret">
  <h2 class="section-title" id="secret"><span>Secret keys</span> Never in a browser</h2>
  <p>A secret key (<code>sk_…</code>) belongs on a server you control. A page that contains one gives it to everyone who opens the page, and it can be used from anywhere: it has no origin check. This site’s PHP uses a secret key and the SDK, and never sends it to a browser. The SDK can tell the two apart from the prefix:</p>
  <pre><code>KeyExposure::fromKey('pk_…') === KeyExposure::Publishable   // may be shipped to a browser
KeyExposure::fromKey('sk_…') === KeyExposure::Secret        // servers only</code></pre>
  <p class="note">This page checks that before it puts a key in its HTML. View the page source: only a <code>pk_</code> key can be there, and a key that isn’t one is never printed.</p>
</section>

<?php
how_this_page_works(__FILE__, [
    'The server decides what key may go in the page: only one the SDK reads as publishable (KeyExposure::fromKey). The key comes from the environment, never from this code.',
    'The browser then asks the API itself with fetch(): Authorization: Bearer pk_…, no cookies. The SDK sets no Origin and is for servers, so the SDK does not make this request.',
    'The price card and the limits come from the API’s answers, and the failure paths (403 forbidden-origin, 401, 429, a request the browser blocked) are said in words.',
    'Pages that use a key are marked noindex.',
], []);
page_end();
