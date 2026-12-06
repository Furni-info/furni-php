# 14. Hotels and presence

One hotel's card, how many people are online now, and how that moved over time.

Executed in CI: `examples/guides/presence.php`.

```php
$card = $client->hotels()->get(Hotel::NL);                          // population, activity, market
$card = $client->hotels()->with(HotelData::Presence)->get(Hotel::NL);  // exactly the groups you name
$now  = $client->hotel(Hotel::NL)->presence()->get();                 // online now
$day  = $client->hotel(Hotel::NL)->presence()->history()
    ->between('2026-09-17T00:00:00Z', '2026-09-18T00:00:00Z')->bucket(PresenceBucket::Hour)->page();
```

## A card

`hotels()->get()` returns the same `HotelEntry` as the hotel list, so one template renders one
card or nine. Without `with()` the card carries the three summary groups (`population`,
`activity`, `market`); with `with()` it carries exactly the groups named, so ask for all four to add
presence. The SDK always names them on the wire, never relying on a server default.

- A group a hotel does not have yet is null, with its reason in
  `$card->meta()->availability->group('population')`: `SummaryNotStarted` for a hotel added later,
  `ActiveCountsNotStarted` until the presence collection records activity, `PresenceNotStarted` for
  presence. The relation is `Unavailable` (guide 3); never render such a group as zero.
- `activity->active24h` and `active7d` count **tracked** users seen online, so they undercount the
  hotel. `population->trackedUsers` is what Furni.info holds, not registrations.
- `market->trades24h` and `creditVolume24h` stay null until the daily market history defines its
  closed day.
- `HotelData::Presence` costs one more unit, on the list and on a card. `estimatedCost()` counts
  it before any request (guide 9).

## Online now: three numbers, none of them "the players online"

```php
$now->online->confirmed;    // users in the presence set confirmed recently (logouts lag up to 15 min)
$now->online->estimated;    // a capture–recapture estimate of everyone online; null when none was published
$now->rooms->openFloor;     // occupants of open public rooms only
$now->meta()->availability->state;   // Stale (ConfirmationOverdue) past 5 minutes: still served
```

Together they bound the number online; none of them is it. `estimated` is never below `confirmed`,
and null means the estimator published nothing (too small a sample, an error), never zero. The
snapshot is `near_realtime`: re-asked within a minute (guide 6).

## The series

`history()` is ascending, one point per bucket, and **dense**: every bucket of the range is served.

- **Gaps are unmarked at the source.** An empty bucket has `samples` 0 and every count null
  (`$point->isEmpty()`); a bucket with fewer samples than nominal had a partial gap. Nominal per
  bucket: about 3 room-floor + 1 presence samples at 5 minutes, 30 + 12 an hour, 720 + 288 a day.
- The last bucket can still be running: `$point->isOpen()`.
- Ranges are the server's to judge: `Minute` buckets for up to 2 days, `FiveMinutes` up to 31
  days, 400 days at most. Anything else is `InvalidParameterException`; the SDK does not guess.
- Without `between()` the server serves the last 7 days by its own clock; the SDK never fills in a
  time from yours. Times go out in UTC at whole seconds, and a string must look like
  `2026-09-17T00:00:00Z`.
- The series starts the day retention began and is never backfilled: a range wholly before it is
  empty and `emptiness()` says `KnownEmpty`; a `from` before it is clamped
  (`meta()->coverage->since`). A hotel with nothing retained throws `DataUnavailableException`.

## Testing a hotel page

`Furni\Testing\HotelFixtures` serves every case above to `MockTransport` (guide 8): NL complete,
DE stale presence, FI a hotel without summaries yet, TR without presence.

```php
$client = Furni::client('test-key', transport: HotelFixtures::transport());
```

Back to the [guide index](README.md).
