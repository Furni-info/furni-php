<?php

declare(strict_types=1);

/*
 * The Render studio: /studio.php
 *
 * Furni.info draws furni, avatars and rooms as images. This site's pages show how to ask for them:
 * every picture here is a URL the SDK built, which your browser loads; the page shows the URL and
 * the PHP that made it. No key is involved.
 */

require __DIR__.'/../bootstrap.php';

page_start('Render studio', 'studio', noindex: true);
$needs = studio_needs_render();
?>
<header class="page-head">
  <p class="eyebrow">Render</p>
  <h1>Render studio</h1>
  <p class="lede">Furni.info draws furni, avatars and whole rooms as images. Change an option, and see the address that asks for it and the PHP that builds that address.</p>
</header>

<?php if ($needs !== null): ?><p class="avail avail--not-covered" role="status"><?= e($needs) ?></p><?php endif ?>

<section class="block" aria-labelledby="tools">
  <h2 class="section-title" id="tools"><span>Tools</span> What you can draw</h2>
  <ul class="rows">
    <li><span><a href="<?= e(url('/studio-avatar.php')) ?>">Avatar</a><br><span class="muted">A look from its figure: direction, gesture, action, effect, headshot.</span></span></li>
    <li><span><a href="<?= e(url('/studio-furni.php')) ?>">Furni</a><br><span class="muted">An item in its states and directions, as a still or an animation.</span></span></li>
    <li><span><a href="<?= e(url('/studio-room.php')) ?>">Room</a><br><span class="muted">A room from a plan, a door, decor and items: a small document the renderer draws.</span></span></li>
  </ul>
</section>

<section class="block" aria-labelledby="how">
  <h2 class="section-title" id="how"><span>How</span> An image is an address</h2>
  <p>A render needs no key and costs nothing against your quota: you build a URL, and an <code>&lt;img&gt;</code> loads it. The SDK builds that URL the same way every time (<code>$client->render()</code>), and throws at build time for anything the server would refuse, so a mistake is a sentence here and never a broken picture.</p>
  <ul>
    <li><strong>A still is the default.</strong> The plain image is a webp that never moves. An animation is a separate, explicit apng or gif, and a visitor who asks for less motion gets the still.</li>
    <li><strong>A bigger picture is a bigger render</strong>, not a stretched one: <code>@2x</code> up to <code>@4x</code>.</li>
    <li><strong>No Habbo’s name is needed.</strong> An avatar is drawn from its figure, which a profile’s own card carries.</li>
    <li><strong>Renders are cached by address</strong>, and the server draws a new one only when an address is new, which is why a first render can be slower than a repeat.</li>
  </ul>
</section>

<?php
how_this_page_works(__FILE__, [
    'Nothing on this page asks the API: the pictures on the tool pages are loaded by your browser from the URLs the SDK’s render() builders made.',
    'Pages that name no Habbo and carry no key are still marked noindex while they are being built.',
], []);
page_end();
