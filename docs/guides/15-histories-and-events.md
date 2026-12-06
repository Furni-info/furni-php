# 15. Histories and events

What changed, for a user, a group or a room, and the hotel's activity ticker. Every history is a
stream of events, newest first.

Executed in CI: `examples/guides/histories.php`.

```php
$user = $client->hotel(Hotel::NL)->users()->item($habboId);
$user->timeline();                                   // every per-user event (cost 2 per request)
$user->names();  $user->mottos();  $user->levels();  $user->outfits();
$user->friends()->events();  $user->groups()->events();  $user->rooms()->events();
$user->sessions()->between($from, $to);
$nl->groups()->item($groupId)->members()->events();
$nl->rooms()->item($roomId)->names();  $nl->rooms()->item($roomId)->owners();
$nl->activity()->types(EventType::UserCameOnline)->page();
```

Every stream has `page()`, `stream()`, `first()` and `take(n)->list()`, and `since()` (or
`between()` on sessions and the ticker). Streams with several types have `types(EventType ...)`;
a type the stream never serves is refused before any request. One-type streams (names, mottos,
levels, outfits, a room's names) have no `types()`.

## One event, one shape

```php
match ($event->type) {
    EventType::UserRenamed => "{$event->before?->name} → {$event->after?->name}",
    EventType::UserGroupJoined => "joined {$event->object?->name}",
    EventType::UserLevelUp => "level {$event->after?->level}",
    default => '…',              // a type this SDK version does not know: Unrecognized, raw() kept
};
```

`subject` is what the event is about; `object` the counterpart (the group joined, the friend
added, the room lost). `before` and `after` are `EventState`s: each type fills its own fields
(the class docblock lists them) and leaves the others null. On the activity feed, outfit events
carry the figure without parts and level-ups the level without experience.

## Word events honestly

- **When:** an event happened between `timing->earliest` and `timing->latest`. With no
  `earliest`, say "by" `latest`. `detectedAt` is when Furni.info noticed it, never when it
  happened. A badge "first seen" at a user's first collection was earned any time before: those
  come as a batch with no `earliest`.
- **Removals** (`$event->isRemoval()`: friend removed, group left, room lost, member left, owner
  lost) never assert a cause. Say "no longer friends", "no longer in", never "unfriended",
  "kicked" or "deleted".
- `since` on a friendship is the edge's first sighting, not when the friendship began.
- `isAdmin` null means the role at the time is not recorded; it is not "not an admin".

## The newest two minutes are never served

Every stream holds back rows younger than its settling window (120 s), so a row that becomes
visible late surfaces ahead of the page, not inside one. A "live" widget therefore lags by at
least two minutes, by design.

## Catching up: `watch()`

```php
$delta = $user->timeline()->watch($stored === null ? null : Watermark::fromString($stored))->poll();
foreach ($delta as $event) {
    $seen[$event->id] = $event;            // upsert by id: the overlap repeats recent events
}
$stored = $delta->watermark?->toString();
```

Each poll returns the events since the watermark, oldest first, and the next watermark: the
newest `detected_at` served minus the 120 s window, never your clock. The first poll walks the
whole stream.

**The activity feed has no `watch()`.** It is a filtered view over public profiles, not an
append-only log: a profile turned private leaves it, and one turned public again re-enters with its
recent events at their original times. A page can lose rows, or gain rows inside a range already
served, so no delta over it is sound. Poll its head page for a ticker, and use a user's own streams
for anything you keep.

## When a history is empty or missing

- `known_empty` (`NoChangesObserved`, `NoSessionsInRange`, `NoEventsInWindow`): the user was
  observed and nothing changed. `emptiness()` says `KnownEmpty`.
- `not_collected` throws `DataUnavailableException`, with the reason: `UserNotVisited` (never
  observed directly), `NoBaselinePull` (the list was never pulled), `RoomsNotCollected`,
  `ProgressionNotCollected`, `PresenceNotTracked` (never in the presence set). A stream never
  withholds rows it holds: `not_collected` means there are none.
- A friend or group stream known only from the other side is partial: `complete` false,
  `OwnListNotCollected`.
- Every stream of a private user throws `PrivateProfileException`.
- A lost room keeps its names and owners (with `RoomOwnerLost`) while its detail is a 404.

## Sessions

A session's ends are accurate to `precisionSeconds` (one poll cycle). A session shorter than one
cycle is invisible, and a gap in observation can split one in two. `isOpen()` is a session still
running.

## Following a feed in a worker

The market log (guide 12) and the activity ticker can also be followed as they are written,
through each hotel's **feed**: a cacheable head that says what is new and immutable
batches shared by every app. Following costs nothing against your quota. It needs your app's feed
token (`Furni::client(…, feedToken: 'ft_…')`), which is not your API key: batches are fetched
without any credential.

```php
$nl = $client->hotel(Hotel::NL);
$follow = $nl->market()->events()->types(MarketEventType::OfferListed)->follow(FeedStart::resume($store->checkpoint()));

foreach ($follow as $item) {
    match (true) {
        $item instanceof MarketEvent      => $store->upsert($item->id, $item->revision, $item),   // idempotent
        $item instanceof EventCorrected   => $store->replaceIfNewer($item->id, $item->revision, $item->event),
        $item instanceof EventRetracted   => $store->removeIfNewer($item->id, $item->revision),
        $item instanceof FeedCheckpointed => $store->saveCheckpoint((string) $item->checkpoint), // after each batch
        default                           => null,   // FeedCaughtUp, FeedRecovered, FeedUnavailable
    };
}
```

- **A follower is a blocking loop for a worker** (a queue worker, a daemon), never a web request.
  It polls the head every `poll_interval_s` (15 s) plus 0–5 s of jitter. For a cron job, `poll()`
  runs one cycle and returns a `FeedPoll`: its `items`, the `checkpoint`, and `nextPollSeconds`.
- **Start modes** (`FeedStart`): `latest()` (the default: future events only), `earliest()` (replay
  what the feed retains: 7 days market, 3 days activity), `since($time)` (from a time, through the
  keyed log first), `resume($checkpoint)` (a saved checkpoint, or `latest` when it is missing or
  corrupt).
- **Save the checkpoint per batch.** `FeedCheckpointed` follows each batch's events: save it with
  their effects, in one transaction where you can. It is an opaque string (`(string) $checkpoint`).
- **At least once.** A batch can arrive again (after a crash before the checkpoint was saved, or
  overlapping a recovery). Keep the highest `revision` per `id`: `event.corrected` arrives as
  `EventCorrected` (the complete new event), `event.retracted` as `EventRetracted`. Unknown event
  types are skipped.
- **Order.** Within a batch, events are in detection order. Across batches they are in publication
  order, so a late event arrives later with its original `detectedAt`: sort by `timing->detectedAt`
  only for chronology.
- **Recovery runs by itself.** A new generation (a rebuild), a gap past retention, or a `since()`
  start runs the catch-up fence: the keyed log from just before the checkpoint (normal quota),
  then the feed again. A withdrawn batch (an erasure or an incident) is refetched from the keyed
  log for its window. Each yields `FeedRecovered`. Recovered events arrive **oldest first**, like
  the feed's own, so replayed state (a latest price, a last outfit) ends right; the keyed log pages
  newest first, so the SDK reads it in time slices (6 h), each reversed, and splits a slice above
  10,000 events. Overlap with what you hold is expected.
- **Batches come only from the API origin.** A head whose `batch_url` is neither relative nor on
  your configured base URL's origin is refused (`FeedUnavailable`, reason
  `batch-url-not-same-origin`): nothing is fetched from another host.
- **Filters are local.** `types()` and `filter(classname:)` carry over from the log query and are
  applied as batches arrive: batches are shared by every app.
- **Nothing new, or late.** `FeedCaughtUp` says the follower holds every published batch; its
  `watermark` says how far the chain is cut. A chain with nothing published yet (or not collected)
  yields `FeedUnavailable`. A `429` or `503` waits as long as `Retry-After` says; other failures back
  off (1 s doubling to 5 min, jittered). A failure never means "no events".

## Testing

`Furni\Testing\EventFixtures` serves every case above to `MockTransport` (guide 8), with
`UserFixtures`' people, and answers every `UserFixtures` route too:

```php
$client = Furni::client('test-key', transport: EventFixtures::transport());
```

For a follower, `Furni\Testing\FeedServer` serves a head, batches and the keyed logs, and lets a
test publish, hide, withdraw, expire and regenerate chains. Give the client its token and the same
`FakeClock` (and a `FakeSleeper`), and waiting takes no time:

```php
$clock = new FakeClock('2026-11-27T10:00:00Z');
$server = new FeedServer($clock);
$client = Furni::client('test-key', feedToken: FeedServer::TOKEN, transport: $server->transport(), clock: $clock, sleeper: new FakeSleeper($clock));
$server->publish(Feed::MarketEvents, Hotel::NL, [FeedServer::marketEvent('01JFX00000000000000000001', 'market.price_dropped', '2026-11-27T09:58:00Z')]);
$poll = $client->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest())->poll();
```

Back to the [guide index](README.md).
