# 16. The shop

The in-game catalogue as Furni.info last observed it: the page tree, a page's offers, the limited
editions and when an item was in the shop at what price. **NL only**, observed every six hours.

Executed in CI: `examples/guides/shop.php`.

```php
$shop = $client->hotel(Hotel::NL)->shop();

$tree = $shop->pages()->get();              // ShopPages: ->pages (nested), ->publicationObservedAt
$flat = $shop->pages()->flat()->get();      // the same pages, flat, with parentId
$page = $shop->page($pageId)->get();        // ShopPageDetail: ->page, ->offers
$shop->offers()->filter(classname: 'seaside_c26_chestb', currency: ShopCurrency::Credits, club: 0, limited: false, pageId: $pageId)
     ->sortBy(ShopOfferSort::Credits)->page();                                   // ShopOffer
$shop->limited()->sortBy(ShopLimitedSort::Remaining)->take(10)->list();          // ShopLimited
$shop->history('seaside_c26_chestb')->filter(open: true)->page();                // ShopPresenceInterval
```

The lists page and stream as in guide 4 (offers and limited 500 per page, history 200). Every
request costs 1.

## Only NL

On any other hotel every call throws `DataUnavailableException` with `reasonCode`
`HotelShopNotCollected`. The SDK does not check that itself: `meta()->coverage->hotels` says which
hotels are observed, and the server decides.

## Page ids belong to one publication

The game renumbers its catalogue pages whenever it republishes (about every other day). Keep a page
id together with `publicationObservedAt`, and read a `NotFoundException` from `page($id)` as "re-read
the tree", not "this page never existed". The `pages` of a history interval are informational:
never look them up in today's tree.

## When the page index is missing

For a publication whose catalogue index was not archived, the `page_index` group is not collected:
every page's `name`, `parentId`, `icon` and `order` are null, `children` is null (not `[]`), and the
tree comes back flat whatever `flat()` says. Offer `pages` have null names too. `$page->isIndexed()`
says which case you have, and the answer's `meta()` says why. Today no index has been archived, so
the live tree is flat and unnamed: build the page for that case first.

```php
$tree = $shop->pages()->get();                                   // ShopPages, a Result
$index = $tree->meta()->availability->group('page_index');       // null when the index is there
if ($index !== null) {
    echo "Page names are not archived yet ({$index->reason}).";  // catalog-index-not-archived
}
echo 'Observed '.$tree->meta()->freshness->asOf->format('H:i').($tree->meta()->availability->isStale() ? ' (overdue)' : '');
```

`$shop->page($id)->get()` (a `ShopPageDetail`) carries the same `meta()`.

In an indexed tree, `children` nests to the catalogue's own depth (no fixed bound); a leaf has
`children: []`.

## Prices, products and limited counters

- `ShopPrice`: `credits` and `points`; `pointType` (`Diamonds`, `Duckets`, `Other`: a seasonal
  currency the API does not name) is null exactly when `points` is 0. A price of 0 and 0 is free.
  Prices are the NL catalogue's.
- An offer can be listed on several pages, and `isBundle()` when it sells several products. A
  product's `item` is a furni or badge `Ref`; effects, bots, pets and unmapped products have none.
- `ShopLimited` wraps the offer (`->offer`) with `soldShare` and `firstSeenAt`. `remaining` is as old
  as `meta()->freshness->asOf`, up to six hours: a sell-out inside the window shows the previous
  count. Say "137 left as of 06:03", never "137 left".
- **Stale is data.** When the latest observation is overdue (`ShopObservationOverdue`), answers
  are still served: show them with their age.

## History

`history($classname)` lists one item's presence intervals, newest first, keyed by the **furni's**
classname (an offer selling several furni appears under each, `amount` units of it; `price` is the
whole offer's, not per unit): one interval is one offer at one price, so a price change closes an interval and opens the next. Appearance and removal are
known only to a six-hour window (`timing->earliest` to `latest`), and before 2026-08-04 the gaps
were up to two weeks wide. Nothing since collection began (2026-05-01) is `KnownEmpty`
(`never-in-shop-since-tracking`).

## Empty is data

`page-has-no-offers`, `no-offers-match`, `no-limited-offers` and `never-in-shop-since-tracking` are
empty results whose `emptiness()` is `KnownEmpty`, never errors.

## Testing a shop page

`Furni\Testing\ShopFixtures` serves contract-valid answers for every case above to `MockTransport`
(guide 8): a tree, the same flat, an unindexed publication, every page of the tree and a renumbered
id's 404, offers for every filter and a second page, limited offers (one sold out), a history closed
and reopened, and `not_covered` on every hotel but NL.

```php
$client = Furni::client('test-key', transport: ShopFixtures::transport());
$client = Furni::client('test-key', transport: ShopFixtures::transport(indexed: false, stale: true));
$client = Furni::client('test-key', transport: (new MockTransport())->push(ShopFixtures::limitedNone()));
```

Every fixture in `all()` is valid against the pinned contract, including `offersOtherPoints()` and the
three-level `pagesDeep()`.

Back to the [guide index](README.md).
