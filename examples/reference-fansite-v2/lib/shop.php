<?php

declare(strict_types=1);

/*
 * The words for the in-game shop (S9), NL only. The rules:
 * - never "now in the shop": the shop is observed every few hours, so everything is "as last observed";
 * - a price says only what the catalogue publishes: no points is never "0 diamonds", and a points
 *   currency the API doesn't name is never given a name;
 * - page ids belong to one edition of the shop: a page that is gone was renumbered, not "never there";
 * - a stretch in the shop ends at "last seen": the catalogue says when it was missing, never why.
 * Every number in these sentences comes from the answer or from schema 05, cited beside it.
 */

use Furni\Data\Shop\ShopLimited;
use Furni\Data\Shop\ShopOffer;
use Furni\Data\Shop\ShopPage;
use Furni\Data\Shop\ShopPageRef;
use Furni\Data\Shop\ShopPresenceInterval;
use Furni\Data\Shop\ShopPrice;
use Furni\Data\Shop\ShopProduct;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\PointType;
use Furni\Enums\ProductKind;
use Furni\Hotel;
use Furni\Meta\Availability;
use Furni\Meta\GroupAvailability;
use Furni\Meta\Meta;

/** The one hotel whose shop Furni.info observes (schema 05: "NL only"). */
const SHOP_HOTEL = Hotel::NL;

/**
 * A price as the catalogue publishes it (05 ShopOffer.price): credits, plus points of a type, where
 * `point_type` is null only when there are no points. `other` is a points currency the API doesn't
 * name (a seasonal one), so the page doesn't either.
 */
function shop_price(ShopPrice $price): string
{
    $parts = [];
    if ($price->credits > 0) {
        $parts[] = plural($price->credits, 'credit', 'credits');
    }
    if ($price->points > 0) {
        $parts[] = match ($price->pointType) {
            PointType::Diamonds => plural($price->points, 'diamond', 'diamonds'),
            PointType::Duckets => plural($price->points, 'ducket', 'duckets'),
            default => plural($price->points, 'point', 'points').' in a seasonal currency',
        };
    }

    return $parts === [] ? 'Free' : implode(' + ', $parts);
}

/**
 * When the shop was looked at, from the answer: "As Furni.info last observed the shop, … It is
 * observed every 6 hours." Never "now".
 */
function shop_when(Meta $meta): string
{
    $hours = $meta->freshness->cadenceSeconds === null ? null : intdiv($meta->freshness->cadenceSeconds, 3600);

    return 'As Furni.info last observed the shop, '.market_time($meta->freshness->asOf).'.'
        .($hours === null ? '' : ' It is observed every '.e(plural($hours, 'hour', 'hours')).', so anything that came and went in between isn’t seen.');
}

/**
 * A shop answer's notes. Not covered is one hotel's catalogue not being watched, never an outage.
 *
 * @return list<array{kind: string, text: string}>
 */
function shop_notes(Availability $availability, ?DateTimeInterface $trackingSince = null): array
{
    $reason = $availability->reasonCode;
    $note = match ($availability->state) {
        AvailabilityState::NotCovered => ['kind' => 'not-covered', 'text' => match ($reason) {
            AvailabilityReason::HotelShopNotCollected => 'Furni.info watches the shop on '.hotel_name(SHOP_HOTEL).' only. Other hotels’ catalogues may differ.',
            default => 'Furni.info doesn’t watch this hotel’s shop.',
        }],
        // 05: stale when the latest observation is older than 12 hours; what it has is still shown.
        AvailabilityState::Stale => ['kind' => 'stale', 'text' => match ($reason) {
            AvailabilityReason::ShopObservationOverdue => 'Stale: the shop hasn’t been observed for over 12 hours. This is the last observation.',
            default => 'Stale: this is older than it should be.',
        }],
        AvailabilityState::KnownEmpty => ['kind' => 'empty', 'text' => match ($reason) {
            AvailabilityReason::PageHasNoOffers => 'This page listed no offers when last observed.',
            AvailabilityReason::NoOffersMatch => 'No offer in the shop matched when last observed.',
            AvailabilityReason::NoLimitedOffers => 'No limited offers were in the shop when last observed.',
            AvailabilityReason::NeverInShopSinceTracking => 'Not seen in the shop since Furni.info started watching it'.($trackingSince === null ? '' : ' ('.day($trackingSince).')').'. That isn’t “never in the shop”.',
            default => 'Furni.info looked, and there is nothing here.',
        }],
        AvailabilityState::Available => null,
        default => ['kind' => 'unavailable', 'text' => 'Unavailable right now: Furni.info couldn’t serve this part.'],
    };

    return $note === null ? [] : [$note];
}

/** The notes above a shop block, as status boxes. */
function shop_boxes(Availability $availability, ?DateTimeInterface $trackingSince = null): void
{
    foreach (shop_notes($availability, $trackingSince) as $note) {
        echo '<p class="avail avail--'.e($note['kind']).'" role="status">'.e($note['text']).'</p>';
    }
}

/** Why page names are missing, from the `page_index` group (05). Null when they aren't. */
function shop_index_note(?GroupAvailability $index): ?string
{
    if ($index === null || $index->state !== AvailabilityState::NotCollected) {
        return null;
    }

    return match ($index->reasonCode) {
        AvailabilityReason::CatalogIndexNotArchived => 'Page names weren’t archived for this edition of the shop, so pages are listed by number, without names or nesting.',
        default => 'Page names aren’t available for this edition of the shop.',
    };
}

/**
 * Why a page id stopped answering. 05 ShopPresenceInterval.pages: "page ids renumber wholesale on
 * every republish (about every other day)".
 */
function shop_renumbered_reason(): string
{
    return 'Habbo renumbers its catalogue pages each time it republishes the shop, about every other day.';
}

/** A page id that stopped answering, in words: renumbered, never "never existed". */
function shop_renumbered_text(): string
{
    return 'That page number is from an older edition of the shop. '.shop_renumbered_reason().' The page probably still exists under another number: find it again in the page list.';
}

/** A page's name, or its number when this edition's names weren't archived (never a made-up name). */
function shop_page_label(int $pageId, ?string $name): string
{
    return $name ?? 'Page '.$pageId;
}

/** A product of an offer: "3 × Troon", a badge, or what kind of thing it is when it isn't an item. */
function shop_product(ShopProduct $product): string
{
    $amount = $product->amount > 1 ? e($product->amount).' × ' : '';

    return $amount.match ($product->kind) {
        ProductKind::Furni => $product->item === null
            ? 'an item Furni.info can’t name'
            : '<a href="'.e(url('/item.php', ['cn' => $product->item->id])).'">'.e(ref_name($product->item)).'</a>',
        ProductKind::Badge => 'badge '.($product->item === null ? '' : e(ref_name($product->item)).' <code>'.e($product->item->id).'</code>'),
        ProductKind::Effect => 'an effect',
        ProductKind::Bot => 'a bot',
        ProductKind::Pet => 'a pet',
        default => 'something this site can’t name',
    };
}

/** One offer as a list row: name, price, who can buy it, stock, gifting, what's in it, where it's listed. */
function shop_offer_row(ShopOffer $offer, bool $withPages = true): string
{
    $facts = [];
    if ($offer->clubLevel > 0) {
        $facts[] = 'for club level '.e($offer->clubLevel).' and up';
    }
    if ($offer->limited !== null) {
        $facts[] = e($offer->limited->remaining).' of '.e($offer->limited->total).' left when last observed';
    }
    $facts[] = match ($offer->canGift) {
        true => 'can be given as a gift',
        false => 'can’t be given as a gift',
        null => null,
    };
    $facts = array_values(array_filter($facts));
    $contents = $offer->isBundle() || ($offer->products !== [] && $offer->products[0]->kind !== ProductKind::Furni)
        ? '<br><span class="muted">contains '.implode(', ', array_map('shop_product', $offer->products)).'</span>'
        : '';
    $pages = $withPages
        ? '<br><span class="muted">listed on '.implode(', ', array_map(static fn(ShopPageRef $p): string => '<a href="'.e(url('/shop-page.php', ['id' => $p->pageId], SHOP_HOTEL)).'">'.e(shop_page_label($p->pageId, $p->name)).'</a>', $offer->pages)).'</span>'
        : '';

    return '<li><span><b>'.e($offer->name).'</b>'.($offer->isLimited ? ' <span class="pill">limited</span>' : '').$contents.$pages
        .($facts !== [] ? '<br><span class="muted">'.implode(' · ', $facts).'</span>' : '').'</span>'
        .'<span><b>'.e(shop_price($offer->price)).'</b></span></li>';
}

/**
 * A limited offer: how much of it sold, as a whole percentage of the last observed counter (05
 * ShopLimited.sold_share = 1 − remaining / total, derived), and what was left.
 */
function shop_limited_row(ShopLimited $limited): string
{
    $offer = $limited->offer;
    $stock = $offer->limited === null ? '' : e($offer->limited->remaining).' of '.e($offer->limited->total).' left when last observed';
    $sold = $offer->limited !== null && $offer->limited->remaining === 0 ? 'sold out when last observed' : e((int) floor($limited->soldShare * 100)).'% sold';

    return '<li><span><b>'.e($offer->name).'</b> <span class="pill">'.$sold.'</span><br><span class="muted">'.$stock.' · in the shop since '.day($limited->firstSeenAt).'</span></span>'
        .'<span><b>'.e(shop_price($offer->price)).'</b></span></li>';
}

/**
 * One stretch an item spent in the shop at one price (05 ShopPresenceInterval): it appeared between
 * two observations (timing), and was last seen at `last_seen_at`; the catalogue says when it was
 * missing, never why. Its page names are as of then and are never linked: those ids are gone.
 */
function shop_interval_row(ShopPresenceInterval $interval): string
{
    $from = $interval->timing->earliest === null
        ? 'first seen '.event_time($interval->firstSeenAt)
        : 'appeared between '.event_time($interval->timing->earliest).' and '.event_time($interval->firstSeenAt);
    $to = $interval->open
        ? 'still there when last observed, '.event_time($interval->lastSeenAt)
        : 'last seen '.event_time($interval->lastSeenAt);
    $pages = array_values(array_filter(array_map(static fn(ShopPageRef $p): ?string => $p->name, $interval->pages)));

    return '<li><span><b>'.e(shop_price($interval->price)).'</b>'.($interval->open ? ' <span class="pill">in the shop</span>' : '')
        .'<br><span class="muted">'.$from.'; '.$to.'</span>'
        .($pages !== [] ? '<br><span class="muted">listed under '.e(implode(', ', $pages)).' then</span>' : '')
        .'</span></li>';
}

/**
 * The page tree as a nested list, or, when this edition's index wasn't archived, the pages by
 * number with their layout and offer count: real, but unnamed, and never given made-up names.
 *
 * @param list<ShopPage> $pages
 */
function shop_tree(array $pages): string
{
    $html = '<ul class="rows shop-tree">';
    foreach ($pages as $page) {
        $html .= '<li><span><a href="'.e(url('/shop-page.php', ['id' => $page->pageId], SHOP_HOTEL)).'">'.e(shop_page_label($page->pageId, $page->name)).'</a>'
            .($page->isIndexed() ? '' : ' <span class="muted">layout '.e($page->layout).'</span>')
            .'</span><span class="muted">'.e(plural($page->offerCount, 'offer', 'offers')).'</span>';
        if ($page->children !== null && $page->children !== []) {
            $html .= shop_tree($page->children);
        }
        $html .= '</li>';
    }

    return $html.'</ul>';
}

/** The shop's own pages, as tabs under the "Shop" menu entry. */
const SHOP_TABS = ['pages' => ['/shop.php', 'Pages'], 'offers' => ['/shop-offers.php', 'Offers'], 'limited' => ['/shop-limited.php', 'Limited'], 'history' => ['/shop-history.php', 'An item’s history']];

/** The top of a shop page: title, the observation rule in one line, and the tabs. */
function shop_head(string $title, string $tab, Hotel $hotel): void
{
    page_start($title.' · Shop', 'shop');
    ?>
<header class="page-head">
  <p class="eyebrow">Shop · <?= e(hotel_name($hotel)) ?></p>
  <h1><?= e($title) ?></h1>
  <p class="lede">The in-game catalogue as Furni.info last observed it on <?= e(hotel_name(SHOP_HOTEL)) ?>, never “right now”.</p>
</header>
<nav class="tabs" aria-label="Shop">
  <?php foreach (SHOP_TABS as $key => [$path, $label]): ?>
    <a href="<?= e(url($path, [], $hotel)) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach ?>
</nav>
<?php
}

/**
 * A shop answer that wasn't data: on another hotel the not-covered box and the same page on NL
 * (never switching hotels silently); otherwise the reason or the failure in its place.
 *
 * @param array<string, string> $query the page's own query, to repeat on NL
 */
function shop_unavailable(Furni\Exceptions\FurniException $failure, string $path, array $query): void
{
    if ($failure instanceof Furni\Exceptions\DataUnavailableException && $failure->availability() !== null) {
        shop_boxes($failure->availability());
        if ($failure->availability()->reasonCode === AvailabilityReason::HotelShopNotCollected) {
            echo '<p><a class="button button--ghost" href="'.e(url($path, $query, SHOP_HOTEL)).'">See it on '.e(hotel_name(SHOP_HOTEL)).' →</a></p>';
        }

        return;
    }
    problem_box(describe_failure($failure));
}
