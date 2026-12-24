# 18. Render images and composed rooms

Furni.info renders furni, avatars, clothing and whole rooms as images (`/v1/render/*`, schemas 09).
Renders are **keyless** and public: you build a URL and put it in an `<img>`. The SDK builds the
canonical URL for you, can fetch the bytes and the self-describing headers, and manages *composed
rooms*, the one keyed write surface.

## URLs: no request, no key

**Keyless means uncharged.** Renders, figures, badge art, `meta()->health()`, `meta()->changelog()`,
`coverage()` and feeds never send your key, cost 0, and answer with
`X-RateLimit-Cost: 0`. That set is closed: everything else is charged. Two limits still apply to the keyless
set: the burst and per-address layers. A render served from the cache, or revalidated with a 304, is
free of the render limits too, but a render that has to be made fresh spends a per-address bucket (a 429
with `layer` `ip`), and `fetch(useKey: true)` offers your key to lift that ceiling.

```php
$render = $client->render();            // or \Furni\Render\Render::at() with no client at all

$render->furni('throne')->scale(2)->format(RenderFormat::Png)->direction(2)->state('active')->url();
// https://api.furni.info/v1/render/furni/throne@2x.png?dir=2&state=active

$render->avatar($figure)->headOnly()->url();                        // the 54×62 headshot
$render->user('Example-Ana', Hotel::NL)->effect('dance.1')->format(RenderFormat::Apng)->url();
$render->clothing('clothing_harajukuhair')->color(WearColor::Promo)->mannequin(Mannequin::Ghost)->url();
$render->outfit(new WearPiece('clothing_harajukuhair', color: 'promo'), new WearPiece('clothing_cargopants', color: '3a3a3a'))->url();
$render->part('hr', 'clothing_harajukuhair_M')->url();             // also 'default_180_F' (no classname)
$render->showcase('mini_r24_castle')->floor('xmas14_sand')->pad(2)->url();
$render->storedRoom('G0AMRTF58WXFF8PWR09MFBETFZ')->format(RenderFormat::Apng)->url();
$render->room($spec)->url();                                        // small spec in the URL (GET ?spec=)
```

- Every builder is immutable. `url()` (or casting to string) is canonical: the extension is always explicit
  (default `webp`, always a still: animation is `apng` or `gif`), `@1x` is omitted, options are sorted, and only what you set is emitted.
- **Throws at build time only for what the server rejects** (400/422): a malformed part id (a `_U` suffix,
  no gender), a user render without a real hotel, an outfit with no pieces, an unknown semantic state,
  a negative frame. Where the server **clamps** (scale above 4, showcase `pad`, `wallw`, `ticks`, …) the
  value is passed through unchanged: the server is authoritative and its limits may change.
- `cacheBuster($n)` adds `cb=` and is never added for you. It is a declared no-op for the server and only
  changes the URL a cache keys on: use it while editing a scene, drop it from the URL you publish.
- A `random` colour (`WearColor::Random`) makes the render `no-store`: `isNoStore()` tells you.
- No render is byte-immutable: the same URL can yield new pixels when a furni revision, a library or the
  renderer changes. The ETag moves with it; caches revalidate. The live-user render also follows the
  player's current outfit (an hour of `max-age`).

## Option vocabularies

Closed lists are typed, open ones stay strings. `Gesture` (`sml sad agr srp spk eyb`; the pretty aliases pass as strings),
`Action` (`SIT`, `WAVE`, … and `carry(44)`, `sign(3)`, `drink(1)`, `walkFrame(2)` for the numbered ones), `StateToken`
(`idle`/`active` and their aliases), `GifAlpha`, directions `0`–`7`, `feet` `0`–`40` (the server clamps). Open: `effect`
(about 250, no discovery route in V1; unknown is `422 unknown-effect`), `skin` (a palette id or `RRGGBB`; ids come from
`/figures/{figure}` and `/clothing/{cn}`), and an item's numeric state ids: `$client->furni()->item($cn)->visual()->get()->visual` (states, frame delays, the `idle`/`active` ids, transitions whose ends are null for "any state"; null result when its assets were never extracted) or the `X-Render-States` header of a fetch.

## Badge art

`$client->render()->badge('ACH_Login1')->url()` is the game's own art for a named badge: keyless, cost 0, byte-identical.
A badge with no published art (`image.state` is `missing` on the badge) answers `fetch()` with a
`NotFoundException` that says so (“Badge X2603 has no published art…”): check `image.state` first, or catch it.
An image route answers any error as a 1×1 pixel with an `X-Error` header, so `<img>` never breaks; the SDK
builds the typed exception from that header on every render route.
It is not a render route: no scale and no webp, one option `format(BadgeArtFormat::Gif|Png)`. Asking for a format the code has
no art in is a 404 (never a substitution), and a known code while the API holds no art mirror is `503 unavailable` with a
`Retry-After`. A group's composed badge code is `not-found` here (group badges are not in V1). `fetch()` reads it like a render.

## Hand items

`$client->render()->handItem(1)->mode(HandMode::Drink)->direction(4)->scale(3)->url()` is one hand item's own art
(what an avatar carries or drinks) as a plain image, without an avatar: a picker's thumbnail. Ids and the modes each
has come from `$client->handItems()`. Keyless, browser-safe, `webp` (the default) or `png`; there is no animation, so
`format(Apng|Gif)` throws `InvalidArgumentException` before any request. `mode` is carry (`crr`, the default) or drink
(`drk`); `direction` is `0`–`7` (default `2`) and **exact**, it never snaps to a nearby one as a furni does.
**Since 1.0.0-beta.4.**

**Hand-item ids are the game's own.** The id is the N of `Action::carry(N)` / `Action::drink(N)` and of the text
`handitem<N>`. Until 2026-12-17 the API keyed `/hand-items` and this route by the number of the art's sprite, which
did not match; the same number can now be a different item, and rows that existed only as sprite numbers are gone.
Re-read ids from `$client->handItems()` rather than keeping ones saved earlier. Carry and drink resolve separately, so
an item can have art in one mode only.

`fetch()` adds what the server says about the art: `$image->mode()`, `$image->direction()`,
`$image->availableDirections()` (the directions that have art in that mode) and `$image->availableModes()`.
Unlike the avatar render, which draws nothing for an id without art, this route answers `404` so a picker can tell:

- `NoSuchHandItemException` (`no-such-hand-item`): the id is not in the hand-item reference (`$client->handItems()`, ids 0–9999).
  The avatar render does not fail for such an id (`crr=N`, `drk=N`): it draws the game's default art.
- `NoHandItemArtException` (`no-hand-item-art`): the id is listed but has no art for that mode and direction. Its
  `availableDirections()` and `availableModes()` say what to ask for instead (both from the problem body, or from the
  `X-Available-*` headers when the answer was an error pixel). An empty `availableDirections()` means the mode has no art at all.
- `400 invalid-hand-item-id` (not a number, or ten digits or more) and `400 unsupported-format` are `BadRequestException`s with those slugs.

Both 404s are `NotFoundException`s, so code that catches that keeps working.

## Fetching the bytes and headers

```php
$image = $client->render()->fetch($client->render()->furni('rare_dragonlamp')->state('active'));
$image->bytes;  $image->contentType;  $image->etag;
$image->states(); $image->semanticStates();   // ['idle' => 0, 'active' => 1]
$image->frames(); $image->isAnimated(); $image->hasAnimation(); $image->behavior();
```

Every `X-Render-*` header has a typed accessor (null when the route does not send it), and `header($name)`
reads any other. For a room, `tileOrigin()` and `pixelOf($x, $y, $z)` do the pixel arithmetic of schemas (re-read the origin on every render: the tight crop moves it). `availableParts()` lists the sections
an icon request can ask for, on success and on error alike. A furni render of 64-px art also sends
`canvasOrigin()` (**Since 1.0.0-beta.4**): `[x, y]`, where in the delivered image the room point lies that the item stands on as a
floor item (output pixels, either number may be negative). To lay the image over a room render, put its top-left at
`$room->pixelOf($x, $y, $z)` minus `canvasOrigin()` (a wall item's point lies one scaled pixel further right). It is null
for `size=32`, `size=icon` and a `304` answer.

- `fetch()` is keyless. `useKey: true` offers your key to lift the per-address first-render ceiling.
- `ifNoneMatch: $image->etag` revalidates a copy you hold: `$image->notModified` is true and there are no bytes.
- `postedRoom($spec)` sends the spec in a POST body (real rooms exceed URL limits); nothing is stored.
- The SDK's response cache is bypassed (bytes can be large; the browser and CDN cache renders).
- Errors are the usual typed exceptions. An image route may answer an error as a 1×1 pixel; the `X-Error`
  slug is always there, and the SDK builds the exception from it. `429 rate-limit-exceeded` applies only to
  URLs needing a **new** render (cached ones keep serving, 304s and hits cost nothing).
- **Room limits** (**Since 1.0.0-beta.4**). An ad-hoc room render (`room($spec)`, `postedRoom($spec)`) obeys the
  same RoomSpec limits as `composedRooms()->create()`: at most 2,000 floor items (`TooManyItemsException`), 500
  wall items (`TooManyWallItemsException`) and a plan of at most 72 rows of 72 tiles (`InvalidSpecException`),
  all `422`. `create()` checks all three before it sends; `fetch()` and a browser get the answer from the
  server. Only **one** room render that is not already cached runs at a time per address: a second miss
  from the same address while one runs is `RateLimitExceededException` (`429`, `layer()` `ip`) with
  `retryAfter()` of 5 seconds. Cached renders and 304s never take that turn, so a page of repeat room
  images is unaffected; only a burst of brand-new rooms from one address queues behind itself.
  `CapturePendingException` (423) is retryable: `retryAfter()`.

Tests: `Testing\RenderFixtures::answer(...)` as a `MockTransport` handler serves tiny valid images in every format
with the headers above, the error cases and a 304 (see its class doc for the routing).

`fetchPath('/render/furni/x.png?state=1')` is the same fetch for an image proxy that receives a path and query as text:
only image routes relative to the API root pass (`InvalidArgumentException` otherwise: a host, `..`, an encoded slash, a
fragment, another route), and it only ever goes to the API's own origin.

## Stacks and `z: "auto"`: the server works out the heights

**Since 1.0.0-beta.5.** To put furni on top of one another you do not need to know how tall each one is. A
`RoomStack` lists the furni of one tile bottom first; the server rests each on the highest point under its
footprint (the plan's tile height and whatever lies there before it) and uses the furni's own default stack
height. The SDK does no height maths.

```php
use Furni\Render\Room\{FloorItem, RoomSpec, RoomStack, StackItem};

// Three wired boxes on one tile: drawn at z 0, 0.65 and 1.3
$spec = RoomSpec::plan(['xxxxx', 'x000x', 'x000x', 'x000x', 'xxxxx'])
    ->withStack(RoomStack::at(2, 2, dir: 2)->with(
        'wf_trg_at_given_time',
        'wf_act_move_furni_as_group',
        new StackItem('wf_act_show_message', state: '1', dir: 4),   // a state, direction or flag: use a StackItem
    ));

$render->room($spec)->url();                 // or $client->render()->postedRoom($spec)
```

- `RoomStack::at($x, $y, $dir = null)` starts an empty stack and `->with(...)` puts furni on top, a classname or a
  `StackItem` (`state`, `dir`, `ghost`, `hidden`, `animate`; only what you set is sent). The stack's `dir` (the server's
  default is `0`) is the default for its items and an item's own `dir` overrides it. `withStack()` takes several stacks.
- One furni on top of what is already there: `new FloorItem('throne', 2, 2, FloorItem::AUTO)` is `"z": "auto"`. A `z` of
  `null` is simply not sent, which the server reads as `0`; any other string is refused when you build the item.
- Explicit `items` are placed first, then the stacks in order. An unknown classname is skipped and listed in
  `X-Render-Warnings` (`$image->warnings()` when you `fetch()`); it adds no height.
- A stack on a tile with no floor, an empty stack or a bad `dir` is `422 invalid-spec` (`InvalidSpecException`) naming the
  field: the SDK leaves those to the server. A stack's items count toward the 2,000-item limit
  (`TooManyItemsException`), which `composedRooms()->create()` checks first.
- **For a composed room the heights are frozen.** They are worked out once, when the room is created, and never change
  for that id; `composedRooms()->get($id)->spec` returns the items with their `z`, not the stacks (the same scene written
  out with those `z` values is the same stored room). A render from a URL or a POST (`room()`, `postedRoom()`) works them
  out at the time of the request, so it follows a change of a furni's height.
- `RoomSpec::fromArray()` reads `stacks` and `"z": "auto"` and `toArray()` writes them back, so a spec round-trips.

## Composed rooms

Store a `RoomSpec` once and render it by a stable id. Creating and deleting need a **secret** key (a
publishable key gets `SecretKeyRequiredException`, which is *not* a `forbidden-origin`); reading works with either.

A landscape id is `{sky}.{scene}`, read from the decor catalogue (`$client->roomDecor()`, the
`/render/room/decor` route); scenes start at 1 and `0.0` is the default. The landscape shows only
through window items placed on a wall. An unknown but well-formed id is refused with 422
`unknown-landscape` (`UnknownLandscapeException`).

```php
$spec = RoomSpec::plan(['xxxxx', 'x000x', 'x000x', 'xxxxx'])
    ->withDoor(1, 1)
    ->withDecor(floor: '111', wallpaper: '201')
    ->withItem(new FloorItem('throne', 2, 2, dir: 2));

$saved = $client->composedRooms()->create($spec, customId: 'user:8172:draft-2', meta: ['title' => 'Beach']);
$saved->created;            // true: stored now; false: the same spec was already stored (an idempotent re-POST)
$saved->room->png;          // a public URL: your end users never need a key

$client->composedRooms()->get($saved->room->id)->spec;      // the RoomSpec, to round-trip a variant
foreach ($client->composedRooms()->stream('user:8172:draft-2') as $room) { … }   // your list, newest first
$client->composedRooms()->delete($saved->room->id);
```

- The id is a digest of the canonical spec: the same spec has the same id, and a spec can never change in
  place (create a variant, get a new id). Other apps can store the identical spec; the public render URL
  stays valid while any app holds a claim.
- `create()` costs 3. The documented limits are **checked first**, so a wasted cost-3 call never happens:
  body 512 KB, 2,000 floor items, 500 wall items, a plan of at most 72 rows of 72 tiles (`InvalidSpecException`), `meta` 2 KB and a JSON object, `custom_id` 1–64 of
  `A-Za-z0-9_.:-`. A violation throws the same exception the server's answer would (`TooManyItemsException`,
  `TooManyWallItemsException`, `MetaTooLargeException`, `InvalidMetaException`, `InvalidCustomIdException`,
  `PayloadTooLargeException`); the message says it was checked locally. The server stays authoritative.
- The server's own refusals: `SceneTooLargeException` (over 4096×4096), `UnknownLandscapeException` (a well-formed `decor.landscape` id naming no plane), `InvalidSpecException` (`avatars[]`
  is rejected in V1), `QuotaExceededException` (the per-app stored-room quota; `delete()` unused rooms;
  `$client->meta()->quota()->get()->limits->storedRooms` reports the number).
- `get()` of an id that is not yours is `404 unknown-room` (`NotFoundException`).
- `RoomSpec` only sends what you set. `RoomSpec::fromArray()` keeps fields this SDK version does not model,
  so a round trip loses nothing.
