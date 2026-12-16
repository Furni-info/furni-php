<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use FurniClubV2\Erasure\ErasureStore;
use FurniClubV2\Erasure\ErasureSync;
use FurniClubV2\Erasure\Purge;
use PHPUnit\Framework\TestCase;

/** Erasure: an erased Habbo disappears from everything this site keeps, once, and stays gone. */
final class ErasureTest extends TestCase
{
    private string $dir;

    /** @var list<array{id: string, hotel: string, habbo: string, issued_at: string}> */
    private array $notices = [];

    private ?string $expiredCursor = null;

    private int $dispatches = 0;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/furni-club-erasure-'.getmypid().'-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/cache', 0700, true);
        mkdir($this->dir.'/state', 0700, true);
        mkdir($this->dir.'/logs', 0700, true);
        $this->notices = [];
        $this->expiredCursor = null;
        $this->dispatches = 0;
    }

    protected function tearDown(): void
    {
        foreach (['cache', 'state', 'logs'] as $sub) {
            foreach (glob($this->dir.'/'.$sub.'/{,.}*', GLOB_BRACE) ?: [] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            @rmdir($this->dir.'/'.$sub);
        }
        @rmdir($this->dir);
    }

    private function notice(string $id, string $habbo, string $issuedAt = '2026-11-01T10:00:00Z'): void
    {
        $this->notices[] = ['id' => $id, 'hotel' => 'nl', 'habbo' => $habbo, 'issued_at' => $issuedAt];
    }

    /** The erasures route as the API has it, and the profile and name lookup of one sample Habbo. */
    private function api(Request $request): Response
    {
        $path = (string) parse_url($request->url, PHP_URL_PATH);
        if (str_ends_with($path, '/erasures')) {
            $q = MockTransport::queryOf($request);
            if (($q['cursor'] ?? null) !== null && $q['cursor'] === $this->expiredCursor) {
                return MockResponse::problem(410, 'retention-exceeded', 'Past retention.', ['oldest_available' => '2025-11-28T00:00:00Z'], ['Cache-Control' => 'no-store']);
            }
            $rows = array_values(array_filter($this->notices, static fn(array $n): bool => ! isset($q['since']) || $n['issued_at'] >= $q['since']));
            $offset = (int) ltrim($q['cursor'] ?? 'c0', 'c');
            $slice = array_slice($rows, $offset, (int) ($q['limit'] ?? 200));
            $data = array_map(static fn(array $n): array => ['id' => $n['id'], 'subject' => ['kind' => 'user', 'id' => $n['habbo'], 'hotel' => $n['hotel']], 'issued_at' => $n['issued_at']], $slice);

            return MockResponse::envelope($data, MockResponse::meta(['page' => ['count' => count($slice), 'limit' => 200, 'next_cursor' => 'c'.($offset + count($slice))]]), ['Cache-Control' => 'private, no-store']);
        }
        ++$this->dispatches;

        // A profile names its own Habbo (in its address and in its body); a lookup by name names PUBLIC in its body.
        if (preg_match('~/users/(hh[a-z]+-[0-9a-f]+)$~', $path, $m) === 1) {
            $profile = UserFixtures::profile();

            return new Response($profile->status, $profile->headers, str_replace(UserFixtures::PUBLIC, $m[1], $profile->body));
        }

        return UserFixtures::resolve();
    }

    private function client(?ErasureStore $store = null): Client
    {
        return Furni::client('test-key', transport: new MockTransport(fn(Request $r): Response => $this->api($r)), cache: Cache::files($this->dir.'/cache'), erasedSubjects: $store?->guard());
    }

    private function store(): ErasureStore
    {
        return new ErasureStore($this->dir.'/state');
    }

    private function purge(): Purge
    {
        return new Purge($this->dir.'/cache', [$this->dir.'/logs/*.log']);
    }

    /** @return list<string> */
    private function cacheFiles(): array
    {
        return array_map('basename', glob($this->dir.'/cache/furni_*') ?: []);
    }

    public function test_a_purge_removes_every_cached_answer_and_log_line_that_names_the_habbo_and_nothing_else(): void
    {
        $client = $this->client();
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();   // its own page: the id is in the address
        $client->hotel(Hotel::NL)->users()->find('Anyone');                          // a lookup by name: the id is only in the body
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::RECLUSE)->get();     // someone else
        file_put_contents($this->dir.'/logs/site.log', 'a line about '.UserFixtures::PUBLIC."\nan unrelated line\n".UserFixtures::PUBLIC." again\n");
        $before = count($this->cacheFiles());
        self::assertGreaterThanOrEqual(3, $before);

        $removed = $this->purge()->forId(UserFixtures::PUBLIC);

        self::assertSame(['cache' => 2, 'log' => 2], $removed);
        self::assertCount($before - 2, $this->cacheFiles());
        self::assertSame("an unrelated line\n", file_get_contents($this->dir.'/logs/site.log'));
        self::assertSame(['cache' => 0, 'log' => 0], $this->purge()->forId(UserFixtures::PUBLIC), 'deleting what is gone is done');
    }

    public function test_an_id_too_short_or_odd_to_be_a_needle_is_refused(): void
    {
        foreach (['', 'nl', 'hhnl-', 'hhnl-abc', '../etc', 'a b-123456'] as $bad) {
            try {
                $this->purge()->forId($bad);
                self::fail('refused: '.$bad);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_guard_stops_a_cached_copy_being_served_after_an_erasure(): void
    {
        $store = $this->store();
        $client = $this->client($store);
        $user = static fn(Client $c) => $c->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();

        $user($client);
        $user($client);
        self::assertSame(1, $this->dispatches, 'the second read is the cache’s');

        $store->add(Hotel::NL, UserFixtures::PUBLIC);
        $user($client);
        self::assertSame(2, $this->dispatches, 'once erased, the cached copy is never served');
    }

    public function test_the_job_purges_each_notice_once_and_its_position_survives_the_run(): void
    {
        $this->notice('N1', UserFixtures::PUBLIC, '2026-11-01T10:00:00Z');
        $this->notice('N2', UserFixtures::RECLUSE, '2026-11-02T10:00:00Z');
        $client = $this->client();
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();
        $sync = new ErasureSync($this->store(), $this->purge());

        $first = $sync->run($client);
        self::assertSame(['ok', 2], [$first['status'], $first['processed']]);
        self::assertSame(1, $first['purged']['cache']);
        self::assertTrue($this->store()->contains(Hotel::NL, UserFixtures::PUBLIC));
        self::assertTrue($this->store()->contains(Hotel::NL, UserFixtures::RECLUSE));
        self::assertSame(2, $this->store()->count());
        self::assertNotNull($this->store()->cursor());
        self::assertSame('ok', $this->store()->lastRun()['result'] ?? null);
        self::assertSame(2, $this->store()->lastRun()['processed'] ?? null);

        $this->notice('N3', '3'.UserFixtures::PUBLIC, '2026-11-03T10:00:00Z');
        $second = (new ErasureSync($this->store(), $this->purge()))->run($client);
        self::assertSame(1, $second['processed'], 'a new run, from the saved position: only the new notice');
        self::assertSame(3, $this->store()->count());
    }

    public function test_a_notice_delivered_again_changes_nothing(): void
    {
        $this->notice('N1', UserFixtures::PUBLIC);
        $client = $this->client();
        (new ErasureSync($this->store(), $this->purge()))->run($client);
        $erased = $this->store()->count();

        // The position is lost (a restored backup, say): the same notice arrives again.
        @unlink($this->dir.'/state/cursor.txt');
        $again = (new ErasureSync($this->store(), $this->purge()))->run($client);

        self::assertSame(['ok', 1], [$again['status'], $again['processed']]);
        self::assertSame(['cache' => 0, 'log' => 0], $again['purged']);
        self::assertSame($erased, $this->store()->count(), 'recorded once');
    }

    public function test_a_run_that_stops_saves_its_position_and_resumes(): void
    {
        $this->notice('N1', UserFixtures::PUBLIC, '2026-11-01T10:00:00Z');
        $this->notice('N2', 'x', '2026-11-02T10:00:00Z');   // an id this site refuses to use as a needle
        $this->notice('N3', UserFixtures::RECLUSE, '2026-11-03T10:00:00Z');
        $client = $this->client();

        $run = (new ErasureSync($this->store(), $this->purge()))->run($client);
        self::assertSame(['interrupted', 1], [$run['status'], $run['processed']]);
        self::assertTrue($this->store()->contains(Hotel::NL, UserFixtures::PUBLIC), 'what succeeded before the stop is kept');
        self::assertFalse($this->store()->contains(Hotel::NL, UserFixtures::RECLUSE));

        $this->notices[1]['habbo'] = UserFixtures::UNVISITED;   // the bad notice is corrected at the source
        $resumed = (new ErasureSync($this->store(), $this->purge()))->run($client);
        self::assertSame(['ok', 2], [$resumed['status'], $resumed['processed']], 'resumes at the notice that failed, then the next');
        self::assertTrue($this->store()->contains(Hotel::NL, UserFixtures::RECLUSE));
    }

    public function test_a_gap_clears_what_is_cached_about_people_and_resyncs(): void
    {
        $this->notice('N1', UserFixtures::PUBLIC, '2026-11-01T10:00:00Z');
        $client = $this->client();
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::RECLUSE)->get();   // a person entry, not named by any notice
        $store = $this->store();
        $store->saveCursor((string) new \Furni\Erasures\ErasureCursor('c-old'));
        $this->expiredCursor = 'c-old';

        $run = (new ErasureSync($store, $this->purge()))->run($client);

        self::assertSame('gap', $run['status']);
        self::assertSame(1, $run['processed'], 'resynced from the oldest notice the server keeps');
        self::assertGreaterThanOrEqual(1, $run['purged']['cache'], 'every cached answer about people went');
        self::assertSame([], array_filter($this->cacheFiles(), fn(string $f): bool => str_contains((string) file_get_contents($this->dir.'/cache/'.$f), '/users/')));
    }

    public function test_a_404_for_a_habbo_the_site_kept_something_about_is_treated_as_an_erasure(): void
    {
        $client = $this->client();
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();
        $store = $this->store();

        erasure_note_not_found(Hotel::NL, UserFixtures::PUBLIC, $store, $this->purge());
        self::assertTrue($store->contains(Hotel::NL, UserFixtures::PUBLIC));
        self::assertCount(0, array_filter($this->cacheFiles(), fn(string $f): bool => str_contains((string) file_get_contents($this->dir.'/cache/'.$f), UserFixtures::PUBLIC)));

        erasure_note_not_found(Hotel::NL, 'hhnl-neverkept1', $store, $this->purge());
        self::assertFalse($store->contains(Hotel::NL, 'hhnl-neverkept1'), 'an id nothing was kept for is not recorded: a made-up id can’t grow the list');
        erasure_note_not_found(Hotel::NL, 'x', $store, $this->purge());
        erasure_note_not_found(Hotel::NL, null, $store, $this->purge());
        self::assertSame(1, $store->count());
    }

    public function test_an_unreadable_erased_list_never_means_not_erased(): void
    {
        file_put_contents($this->dir.'/state/erased.json', 'not json');

        $this->expectException(\RuntimeException::class);
        $this->store()->contains(Hotel::NL, UserFixtures::PUBLIC);
    }

    /** @return \Furni\Feeds\FeedPoll<object> a poll that only reports a recovery */
    private static function poll(\Furni\Feeds\FeedRecovered $recovered): \Furni\Feeds\FeedPoll
    {
        return new \Furni\Feeds\FeedPoll([$recovered], null, 20.0);
    }

    public function test_the_ticker_drops_what_it_took_from_a_withdrawn_batch(): void
    {
        $event = static fn(string $id, string $at): array => ['id' => $id, 'revision' => 1, 'cn' => 'throne', 'name' => 'Troon', 'sentence' => 'Troon’s price fell', 'window' => 'by 10:00 UTC', 'at' => $at];
        $state = \FurniClubV2\LiveMarket::emptyState();
        $state['events'] = [
            'in-window-a' => $event('in-window-a', '2026-11-27T09:50:00Z'),
            'in-window-b' => $event('in-window-b', '2026-11-27T09:55:00Z'),
            'before' => $event('before', '2026-11-27T09:00:00Z'),
            'after' => $event('after', '2026-11-27T10:30:00Z'),
        ];
        $recovered = new \Furni\Feeds\FeedRecovered('batch-withdrawn', new \DateTimeImmutable('2026-11-27T09:45:00Z'), new \DateTimeImmutable('2026-11-27T10:00:00Z'), 0);

        $after = \FurniClubV2\LiveMarket::apply($state, self::poll($recovered));

        self::assertSame(['after', 'before'], array_keys($after['events']), 'what was taken from the withdrawn window is gone; the rest stays');
        self::assertSame(0, $after['recovered']);

        $other = new \Furni\Feeds\FeedRecovered('since', new \DateTimeImmutable('2026-11-27T09:45:00Z'), null, 0);
        self::assertCount(4, \FurniClubV2\LiveMarket::apply($state, self::poll($other))['events'], 'only a withdrawal drops anything');
    }
}
