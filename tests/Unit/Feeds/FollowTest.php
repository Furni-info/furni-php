<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Feeds;

use Furni\Client;
use Furni\Data\Events\Event;
use Furni\Data\Market\MarketEvent;
use Furni\Enums\MarketEventType;
use Furni\Events\RequestFinished;
use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\NotFoundException;
use Furni\Feeds\EventCorrected;
use Furni\Feeds\EventRetracted;
use Furni\Feeds\Feed;
use Furni\Feeds\FeedCaughtUp;
use Furni\Feeds\FeedCheckpoint;
use Furni\Feeds\FeedCheckpointed;
use Furni\Feeds\FeedPoll;
use Furni\Feeds\FeedRecovered;
use Furni\Feeds\FeedStart;
use Furni\Feeds\FeedUnavailable;
use Furni\Furni;
use Furni\Hotel;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\FeedServer;
use Furni\Testing\MockResponse;
use PHPUnit\Framework\TestCase;

/** `->follow()` over `Testing\FeedServer`: FEEDS-DESIGN–, rule by rule. */
final class FollowTest extends TestCase
{
    private FakeClock $clock;

    private FakeSleeper $sleeper;

    private FeedServer $server;

    protected function setUp(): void
    {
        $this->clock = new FakeClock('2026-11-27T10:00:00Z');
        $this->sleeper = new FakeSleeper($this->clock);
        $this->server = new FeedServer($this->clock);
    }

    private function client(?string $token = FeedServer::TOKEN): Client
    {
        return Furni::client(
            'test-key',
            transport: $this->server->transport(),
            clock: $this->clock,
            sleeper: $this->sleeper,
            feedToken: $token,
            profile: Profile::interactive()->with(transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0),
        );
    }

    /** @param list<string> $ids */
    private function publish(array $ids, string $type = 'market.price_dropped', string $classname = 'throne'): int
    {
        $this->clock->advance(30);

        return $this->server->publish(Feed::MarketEvents, Hotel::NL, array_map(fn(string $id): array => FeedServer::marketEvent($id, $type, $this->clock->now()->modify('-150 seconds')->format('Y-m-d\TH:i:s\Z'), $classname), $ids));
    }

    /**
     * @param FeedPoll<object> $poll
     *
     * @return list<string> what was delivered, as short labels
     */
    private static function labels(FeedPoll $poll): array
    {
        return array_map(static fn(object $item): string => match (true) {
            $item instanceof MarketEvent, $item instanceof Event => $item->id,
            $item instanceof EventCorrected => "corrected:{$item->id}@{$item->revision}",
            $item instanceof EventRetracted => "retracted:{$item->id}@{$item->revision}",
            $item instanceof FeedCheckpointed => "checkpoint:{$item->checkpoint->seq}",
            $item instanceof FeedCaughtUp => 'caught-up',
            $item instanceof FeedRecovered => "recovered:{$item->reason}",
            $item instanceof FeedUnavailable => 'unavailable',
            default => $item::class,
        }, $poll->items);
    }

    public function test_latest_starts_at_the_head_and_then_delivers_each_batch_with_its_checkpoint(): void
    {
        $this->publish(['E1']);
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->follow();

        self::assertSame(['checkpoint:1'], self::labels($follow->poll()), 'latest: future events only');

        $this->publish(['E2', 'E3']);
        $this->publish(['E4']);
        $poll = $follow->poll();
        self::assertSame(['E2', 'E3', 'checkpoint:2', 'E4', 'checkpoint:3', 'caught-up'], self::labels($poll), 'events, then the checkpoint to save with them');
        self::assertSame(3, $poll->checkpoint?->seq);
        self::assertGreaterThanOrEqual(15.0, $poll->nextPollSeconds);
        self::assertLessThanOrEqual(20.0, $poll->nextPollSeconds, 'poll_interval_s + 0–5 s jitter');

        self::assertSame(['caught-up'], self::labels($follow->poll()), 'nothing new');
    }

    public function test_a_poll_carries_the_attribution_the_feed_served(): void
    {
        $this->publish(['E1']);
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->follow();

        $first = $follow->poll();
        self::assertSame(['Furni.info', 'https://furni.info', 'https://furni.info/terms#attribution'], [$first->attribution?->source, $first->attribution?->url, $first->attribution?->terms], 'from the head');

        $this->publish(['E2']);
        self::assertSame('Furni.info', $follow->poll()->attribution?->source, 'and from the batch');
    }

    public function test_the_batch_path_supplies_attribution_when_the_head_has_none(): void
    {
        $server = $this->server;
        $stripped = new \Furni\Testing\MockTransport(static function (\Furni\Http\Request $request) use ($server): \Furni\Http\Response {
            $response = $server->send($request);
            if (! str_ends_with($request->url, '/head')) {
                return $response;
            }
            /** @var array{data: array<string, mixed>} $json */
            $json = json_decode($response->body, true);
            unset($json['data']['attribution']);

            return new \Furni\Http\Response($response->status, $response->headers, (string) json_encode($json));
        });
        $client = Furni::client('test-key', transport: $stripped, clock: $this->clock, sleeper: $this->sleeper, feedToken: FeedServer::TOKEN);
        $follow = $client->hotel(Hotel::NL)->market()->events()->follow();
        $this->publish(['E1']);
        $before = $follow->poll();
        self::assertNull($before->attribution, 'no batch read, no head attribution');

        $this->publish(['E2']);
        $after = $follow->poll();
        self::assertSame('Furni.info', $after->attribution?->source, 'the batch carried it');
    }

    public function test_earliest_replays_what_is_retained_and_resume_continues_from_a_saved_string(): void
    {
        $this->publish(['E1']);
        $this->publish(['E2']);
        $first = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest());
        self::assertSame(['E1', 'checkpoint:1', 'E2', 'checkpoint:2', 'caught-up'], self::labels($first->poll()));
        $saved = (string) $first->checkpoint();

        $this->publish(['E3']);
        $resumed = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::resume($saved));
        self::assertSame(['E3', 'checkpoint:3', 'caught-up'], self::labels($resumed->poll()), 'exactly where it left off');

        self::assertNull(FeedCheckpoint::fromString('fc1.not-base64!'), 'a corrupt checkpoint is no checkpoint');
        self::assertSame(['checkpoint:3'], self::labels($this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::resume('garbage'))->poll()), 'corrupt: latest');
    }

    public function test_a_404_stops_the_chain_for_this_cycle_and_never_skips_a_seq(): void
    {
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest());
        $this->publish(['E1']);
        $this->publish(['E2']);
        $this->publish(['E3']);
        $this->server->hide(Feed::MarketEvents, Hotel::NL, 2);

        self::assertSame(['E1', 'checkpoint:1'], self::labels($follow->poll()), 'seq 2 not visible at this edge yet: seq 3 waits too');
        self::assertSame(['E2', 'checkpoint:2', 'E3', 'checkpoint:3', 'caught-up'], self::labels($follow->poll()), 'retried, not skipped');
    }

    public function test_a_withdrawn_batch_is_refetched_from_the_keyed_log_and_passed(): void
    {
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest());
        $this->publish(['E1']);
        $this->publish(['E2', 'ERASED']);
        $this->publish(['E4']);
        $this->server->withdraw(Feed::MarketEvents, Hotel::NL, 2, 'ERASED');

        self::assertSame(['E1', 'checkpoint:1', 'E2', 'recovered:batch-withdrawn', 'checkpoint:2', 'E4', 'checkpoint:3', 'caught-up'], self::labels($follow->poll()));
    }

    public function test_a_gap_past_retention_runs_the_catch_up_fence(): void
    {
        $this->publish(['E1']);
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest());
        $follow->poll();
        $at = $follow->checkpoint()?->publishedAt;
        self::assertNotNull($at);
        $this->publish(['E2']);
        $this->publish(['E3']);
        $this->server->retain(Feed::MarketEvents, Hotel::NL, 3);

        $before = $this->sleeper->total();
        $poll = $follow->poll();

        self::assertSame(['E1', 'E2', 'E3', 'recovered:retention-exceeded', 'checkpoint:3'], self::labels($poll), 'recovered oldest first, overlapping what was held (at least once), then placed at the head');
        $recovered = array_values(array_filter($poll->items, static fn(object $i): bool => $i instanceof FeedRecovered))[0];
        self::assertInstanceOf(FeedRecovered::class, $recovered);
        self::assertSame($at->modify('-210 seconds')->format('c'), $recovered->from->format('c'), 'left edge: checkpoint − max_publish_lag_s (150) − 60 s');
        self::assertGreaterThanOrEqual(90.0, $this->sleeper->total() - $before, 'waited until head.published_at + 120 s before reading the keyed log');
    }

    public function test_a_new_generation_resyncs_through_the_fence(): void
    {
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest());
        $this->publish(['E1']);
        $follow->poll();
        $old = $this->server->generationOf(Feed::MarketEvents, Hotel::NL);
        $new = $this->server->newGeneration(Feed::MarketEvents, Hotel::NL);
        $this->publish(['E2']);

        $poll = $follow->poll();
        self::assertContains('recovered:generation-changed', self::labels($poll));
        self::assertContains('E2', self::labels($poll));
        self::assertSame([$new, 1], [$follow->checkpoint()?->generation, $follow->checkpoint()?->seq]);
        self::assertNotSame($old, $new);
    }

    public function test_since_starts_with_the_fence(): void
    {
        $this->publish(['E1']);
        $this->publish(['E2']);
        $poll = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::since($this->clock->now()->modify('-1 hour')))->poll();

        self::assertSame(['E1', 'E2', 'recovered:since', 'checkpoint:2'], self::labels($poll), 'oldest first, as feed processing goes');
    }

    public function test_recovery_is_ascending_with_a_bounded_buffer(): void
    {
        foreach (range(1, 6) as $i) {
            $this->publish(["E{$i}"]);
        }
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::since($this->clock->now()->modify('-1 hour')))
            ->recoverySlices(sliceSeconds: 3600, buffer: 2);   // more than 2 events in a slice: split it

        $poll = $follow->poll();

        self::assertSame(['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'recovered:since', 'checkpoint:6'], self::labels($poll), 'ascending across split slices');
        self::assertGreaterThan(2, $this->server->keyedRequests(), 'two hour slices, and the full one split and read again');

        $before = $this->server->keyedRequests();
        $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::since($this->clock->now()->modify('-1 hour')))
            ->recoverySlices(sliceSeconds: 3600, buffer: 100)->poll();
        self::assertSame(2, $this->server->keyedRequests() - $before, 'just over an hour (the lag and 60 s margin included), read an hour at a time');
    }

    public function test_lifecycle_records_unknown_types_and_local_filters(): void
    {
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->types(MarketEventType::PriceDropped)->filter(classname: 'throne')->follow(FeedStart::earliest());
        $this->clock->advance(30);
        $at = $this->clock->now()->modify('-150 seconds')->format('Y-m-d\TH:i:s\Z');
        $corrected = FeedServer::marketEvent('E1', 'market.price_dropped', $at, revision: 2);
        $this->server->publish(Feed::MarketEvents, Hotel::NL, [
            FeedServer::marketEvent('E1', 'market.price_dropped', $at),
            FeedServer::marketEvent('E2', 'market.price_dropped', $at, 'sofa_silo'),       // another item: filtered out
            FeedServer::marketEvent('E3', 'market.price_rose', $at),                        // another type: filtered out
            FeedServer::marketEvent('E4', 'market.teleported', $at),                        // unknown type: skipped
            FeedServer::corrected($corrected),
            FeedServer::retracted('E1', 3, $at),
        ]);

        $poll = $follow->poll();
        self::assertSame(['E1', 'corrected:E1@2', 'retracted:E1@3', 'checkpoint:1', 'caught-up'], self::labels($poll));
        $correction = $poll->items[1];
        self::assertInstanceOf(EventCorrected::class, $correction);
        self::assertInstanceOf(MarketEvent::class, $correction->event);
        self::assertSame(2, $correction->event->revision);
        self::assertSame([1], array_map(static fn(MarketEvent $e): int => $e->revision, array_values(array_filter($poll->events(), static fn(object $e): bool => $e instanceof MarketEvent))));
    }

    public function test_the_activity_feed(): void
    {
        $this->clock->advance(30);
        $this->server->publish(Feed::Activity, Hotel::NL, [
            FeedServer::activityEvent('A1', 'user.renamed', '2026-11-27T09:58:00Z'),
            FeedServer::activityEvent('A2', 'user.levitated', '2026-11-27T09:58:01Z'),   // a type this SDK does not know: skipped
        ]);

        $poll = $this->client()->hotel(Hotel::NL)->activity()->follow(FeedStart::earliest())->poll();

        self::assertSame(['A1', 'checkpoint:1', 'caught-up'], self::labels($poll));
        self::assertSame(Feed::Activity, $poll->checkpoint?->feed);
    }

    public function test_a_chain_with_nothing_published_reports_it_and_keeps_polling(): void
    {
        self::assertSame(['unavailable'], self::labels($this->client()->hotel(Hotel::FR)->market()->events()->follow()->poll()));
    }

    public function test_credentials(): void
    {
        try {
            $this->client(token: null)->hotel(Hotel::NL)->market()->events()->follow()->poll();
            self::fail('a feed token is required');
        } catch (ConfigurationException) {
        }
        $sentBefore = count($this->server->transport()->sent());
        self::assertSame(0, $sentBefore, 'refused before any request');

        $urls = [];
        $client = $this->client();
        $client->events()->listen(static function (object $e) use (&$urls): void {
            if ($e instanceof RequestFinished) {
                $urls[] = $e->url;
            }
        });
        $this->publish(['E1']);
        $client->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest())->poll();

        foreach ($this->server->transport()->sent() as $request) {
            self::assertNull($request->headers->get('Authorization'), "no key on {$request->url}");
        }
        self::assertNotSame([], $urls);
        foreach ($urls as $url) {
            self::assertStringNotContainsString(FeedServer::TOKEN, $url, 'the token never reaches diagnostics');
        }

        $this->expectException(NotFoundException::class);
        $this->client(token: 'ft_ZZZZZZZZZZZZZZZZZZZZZZZZZZ')->hotel(Hotel::NL)->market()->events()->follow()->poll();
    }

    public function test_backoff_honours_retry_after_and_a_503_is_never_no_events(): void
    {
        $this->publish(['E1']);
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest());
        $this->server->failHead(MockResponse::problem(429, 'rate-limit-exceeded', 'Slow down.', ['layer' => 'feed'], ['Retry-After' => '30', 'Cache-Control' => 'no-store']));
        $this->server->failHead(MockResponse::problem(503, 'temporarily-unavailable', 'Down.', [], ['Cache-Control' => 'no-store']));

        $limited = $follow->poll();
        self::assertSame([[], 30.0], [$limited->items, $limited->nextPollSeconds]);
        $down = $follow->poll();
        self::assertSame([], $down->items, 'a 503 delivers nothing and moves nothing');
        self::assertNull($follow->checkpoint());
        self::assertSame(['E1', 'checkpoint:1', 'caught-up'], self::labels($follow->poll()));
    }

    public function test_the_blocking_loop_sleeps_between_cycles_and_stops_after(): void
    {
        $follow = $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest())->stopAfter(2);
        $this->publish(['E1']);
        $this->server->hide(Feed::MarketEvents, Hotel::NL, 1, times: 2);

        $delivered = [];
        foreach ($follow as $item) {
            if ($item instanceof MarketEvent) {
                $delivered[] = $item->id;
                if ($item->id === 'E1') {
                    $this->publish(['E2']);
                }
            }
        }

        self::assertSame(['E1', 'E2'], $delivered);
        self::assertGreaterThanOrEqual(2, count($this->sleeper->sleeps()), 'it waited between cycles');
    }

    public function test_batches_are_fetched_only_from_the_api_origin(): void
    {
        $this->publish(['E1']);
        $client = Furni::client('test-key', headers: ['CF-Access-Client-Secret' => 'cf-secret-value-99'], transport: $this->server->transport(), clock: $this->clock, sleeper: $this->sleeper, feedToken: FeedServer::TOKEN);

        $this->server->batchUrlsAt('https://cdn.example/v1');
        $refused = $client->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest())->poll();
        self::assertSame(['unavailable'], self::labels($refused));
        $unavailable = $refused->items[0];
        self::assertInstanceOf(FeedUnavailable::class, $unavailable);
        self::assertSame('batch-url-not-same-origin', $unavailable->reason);
        foreach ($this->server->transport()->sent() as $request) {
            self::assertStringNotContainsString('cdn.example', $request->url, 'never fetched from the other host');
        }

        $this->server->batchUrlsAt('/v1');
        $this->clock->advance(16);                       // past the cached head's max-age
        $relative = $client->hotel(Hotel::NL)->market()->events()->follow(FeedStart::earliest())->poll();
        self::assertSame(['E1', 'checkpoint:1', 'caught-up'], self::labels($relative), 'a relative template, on the API origin');
        $batch = array_values(array_filter($this->server->transport()->sent(), static fn($r): bool => str_ends_with($r->url, '/1.json')));
        self::assertSame('https://api.furni.info/v1/feeds/market_events/nl/', substr($batch[0]->url, 0, 49));
    }

    public function test_a_checkpoint_for_another_chain_is_refused(): void
    {
        $checkpoint = new FeedCheckpoint(Feed::Activity, Hotel::NL, 'g_aaaaaaaa', 3, null, 0);

        $this->expectException(\InvalidArgumentException::class);
        $this->client()->hotel(Hotel::NL)->market()->events()->follow(FeedStart::resume($checkpoint));
    }
}
