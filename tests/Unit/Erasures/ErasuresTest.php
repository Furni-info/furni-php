<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Erasures;

use Furni\Client;
use Furni\Erasures\ErasedSubjects;
use Furni\Erasures\ErasureCursor;
use Furni\Erasures\ErasureNotice;
use Furni\Erasures\ErasureRetentionExceeded;
use Furni\Erasures\ErasureSyncInterrupted;
use Furni\Exceptions\NotFoundException;
use Furni\Feeds\Feed;
use Furni\Feeds\FeedCheckpointed;
use Furni\Feeds\FeedStart;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\FeedServer;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/** `$client->erasures()` and the opt-in guard: off by default, the app decides. */
final class ErasuresTest extends TestCase
{
    /** @var list<array{id: string, hotel: string, habbo: string, issued_at: string}> */
    private array $notices = [];

    private ?string $expiredCursor = null;

    private bool $profileErased = false;

    private function notice(string $id, string $habbo, string $issuedAt, string $hotel = 'nl'): void
    {
        $this->notices[] = ['id' => $id, 'hotel' => $hotel, 'habbo' => $habbo, 'issued_at' => $issuedAt];
    }

    /** The erasures endpoint as defines it: ascending, a cursor on every page, an inclusive `since`, a 410 past retention. */
    private function erasures(Request $request): Response
    {
        $q = MockTransport::queryOf($request);
        if (($q['cursor'] ?? null) !== null && $q['cursor'] === $this->expiredCursor) {
            return MockResponse::problem(410, 'retention-exceeded', 'That position is past retention.', ['oldest_available' => '2025-11-28T00:00:00Z'], ['Cache-Control' => 'no-store']);
        }
        $rows = array_values(array_filter($this->notices, static fn(array $n): bool => ! isset($q['since']) || $n['issued_at'] >= $q['since']));
        $offset = (int) ltrim($q['cursor'] ?? 'c0', 'c');
        $limit = (int) ($q['limit'] ?? 200);
        $slice = array_slice($rows, $offset, $limit);
        $data = array_map(static fn(array $n): array => ['id' => $n['id'], 'subject' => ['kind' => 'user', 'id' => $n['habbo'], 'hotel' => $n['hotel']], 'issued_at' => $n['issued_at']], $slice);

        return MockResponse::envelope($data, MockResponse::meta([
            'coverage' => ['dataset' => 'erasures', 'hotels' => ['nl'], 'since' => null, 'cadence_class' => 'warm', 'oldest_available' => '2025-11-28T00:00:00Z'],
            'page' => ['count' => count($slice), 'limit' => $limit, 'next_cursor' => 'c'.($offset + count($slice))],   // always present
            'availability' => $rows === [] ? ['state' => 'known_empty', 'reason' => 'no-notices'] : ['state' => 'available'],
        ]), ['Cache-Control' => 'private, no-store']);
    }

    private function client(?ErasedSubjects $erased = null, ?MockTransport $transport = null): Client
    {
        return Furni::client('test-key', transport: $transport ?? new MockTransport(fn(Request $r): Response => $this->erasures($r)), erasedSubjects: $erased);
    }

    public function test_the_list_is_ascending_and_since_is_inclusive(): void
    {
        $this->notice('N1', 'hhnl-00000001', '2026-11-01T10:00:00Z');
        $this->notice('N2', 'hhnl-00000002', '2026-11-02T10:00:00Z');
        $this->notice('N3', 'hhnl-00000003', '2026-11-02T10:00:00Z');

        $ids = array_map(static fn(ErasureNotice $n): string => $n->id, iterator_to_array($this->client()->erasures()->stream(), false));
        self::assertSame(['N1', 'N2', 'N3'], $ids);

        $seen = [];
        $recording = new MockTransport(function (Request $r) use (&$seen): Response {
            $seen[] = $r->operation;

            return $this->erasures($r);
        });
        $this->client(transport: $recording)->erasures()->page();
        self::assertSame(['erasures.list'], $seen, 'the request carries the contract\'s operationId');

        $page = $this->client()->erasures()->since('2026-11-02T10:00:00Z')->page();
        self::assertSame(['N2', 'N3'], array_map(static fn(ErasureNotice $n): string => $n->id, $page['notices']), 'inclusive: ties at the boundary are kept');
        self::assertSame([Hotel::NL, 'hhnl-00000002'], [$page['notices'][0]->hotel, $page['notices'][0]->habboId]);
        self::assertSame('2025-11-28T00:00:00+00:00', $page['oldestAvailable']?->format('c'));
    }

    public function test_sync_calls_the_apps_delete_once_and_resumes_from_its_cursor(): void
    {
        $this->notice('N1', 'hhnl-00000001', '2026-11-01T10:00:00Z');
        $this->notice('N2', 'hhnl-00000002', '2026-11-02T10:00:00Z');
        $deleted = [];
        $erase = static function (ErasureNotice $n) use (&$deleted): void {
            $deleted[] = $n->habboId;
        };

        $first = $this->client()->erasures()->sync($erase);
        self::assertSame([2, false, false], [$first->processed, $first->gap, $first->more]);
        $saved = (string) $first->cursor;

        $this->notice('N3', 'hhnl-00000003', '2026-11-03T10:00:00Z');
        $second = $this->client()->erasures()->sync($erase, ErasureCursor::fromString($saved));
        self::assertSame(1, $second->processed);
        self::assertSame(['hhnl-00000001', 'hhnl-00000002', 'hhnl-00000003'], $deleted, 'each notice exactly once across runs');
        self::assertSame(0, $this->client()->erasures()->sync($erase, $second->cursor)->processed, 'nothing new');
    }

    public function test_a_failing_callback_keeps_the_cursor_at_the_last_success(): void
    {
        foreach (range(1, 3) as $i) {
            $this->notice("N{$i}", "hhnl-0000000{$i}", "2026-11-0{$i}T10:00:00Z");
        }
        $seen = [];
        try {
            $this->client()->erasures()->sync(static function (ErasureNotice $n) use (&$seen): void {
                $seen[] = $n->id;
                if ($n->id === 'N2') {
                    throw new \RuntimeException('database down');
                }
            });
            self::fail('the callback failure surfaces');
        } catch (ErasureSyncInterrupted $e) {
            self::assertSame([1, 'database down'], [$e->processed, $e->getPrevious()?->getMessage()]);
            $cursor = $e->cursor;
        }

        $retried = [];
        $this->client()->erasures()->sync(static function (ErasureNotice $n) use (&$retried): void {
            $retried[] = $n->id;
        }, ErasureCursor::fromString((string) $cursor));
        self::assertSame(['N2', 'N3'], $retried, 'the failed notice again, then on; N1 never twice');
    }

    public function test_a_bounded_run_and_a_gap_past_retention(): void
    {
        foreach (range(1, 3) as $i) {
            $this->notice("N{$i}", "hhnl-0000000{$i}", "2026-11-0{$i}T10:00:00Z");
        }
        $bounded = $this->client()->erasures()->sync(static fn() => null, limit: 2);
        self::assertSame([2, true], [$bounded->processed, $bounded->more]);
        self::assertSame(1, $this->client()->erasures()->sync(static fn() => null, $bounded->cursor)->processed);

        $this->expiredCursor = 'c9';
        $gap = $this->client()->erasures()->sync(static fn() => null, new ErasureCursor('c9'));
        self::assertSame([0, true], [$gap->processed, $gap->gap], 'reported, never a silent restart');
        self::assertSame('2025-11-28T00:00:00+00:00', $gap->resyncFrom()?->format('c'));

        $this->expectException(ErasureRetentionExceeded::class);
        $this->client()->erasures()->page(cursor: 'c9');
    }

    public function test_the_guard_is_off_by_default_and_never_serves_a_cached_erased_profile(): void
    {
        $transport = new MockTransport(fn(Request $r): Response => $this->profileErased ? MockResponse::problem(404, 'not-found', 'No such user.') : UserFixtures::profile());

        $off = $this->client(transport: $transport);
        $off->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();
        $this->profileErased = true;
        self::assertSame('Example-Ana', $off->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get()->name(), 'off: the cached copy is served, as always');

        $this->profileErased = false;
        $set = ErasedSubjects::inMemory();
        $on = $this->client($set, $transport);
        $on->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();
        $this->profileErased = true;
        $set->add(Hotel::NL, UserFixtures::PUBLIC);

        $this->expectException(NotFoundException::class);
        $on->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();   // asked again: the server's 404
    }

    public function test_the_guard_drops_feed_events_about_an_erased_habbo_and_counts_them(): void
    {
        $clock = new FakeClock('2026-11-27T10:00:00Z');
        $server = new FeedServer($clock);
        $clock->advance(30);
        $server->publish(Feed::Activity, Hotel::NL, [
            FeedServer::activityEvent('A1', 'user.renamed', '2026-11-27T09:58:00Z'),
            FeedServer::activityEvent('A2', 'user.motto_changed', '2026-11-27T09:58:01Z'),
        ]);
        $set = ErasedSubjects::inMemory()->add(Hotel::NL, UserFixtures::PUBLIC);
        $client = Furni::client('test-key', transport: $server->transport(), clock: $clock, sleeper: new FakeSleeper($clock), feedToken: FeedServer::TOKEN, erasedSubjects: $set);

        $poll = $client->hotel(Hotel::NL)->activity()->follow(FeedStart::earliest())->poll();

        self::assertSame([], $poll->events(), 'both name the erased Habbo');
        $checkpoint = array_values(array_filter($poll->items, static fn(object $i): bool => $i instanceof FeedCheckpointed))[0];
        self::assertInstanceOf(FeedCheckpointed::class, $checkpoint);
        self::assertSame(2, $checkpoint->droppedErased, 'counted, never silent');
    }

    public function test_a_failing_lookup_propagates(): void
    {
        $guard = ErasedSubjects::fromCallable(static fn(): bool => throw new \RuntimeException('lookup down'));
        $client = $this->client($guard, new MockTransport(static fn() => UserFixtures::profile()));
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();

        $this->expectExceptionMessage('lookup down');
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();   // the cache lookup asks the guard
    }
}
