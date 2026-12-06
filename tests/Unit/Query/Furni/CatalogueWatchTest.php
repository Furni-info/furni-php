<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Furni;

use Furni\Client;
use Furni\Enums\FurniType;
use Furni\Furni;
use Furni\FurniData;
use Furni\FurniSort;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Results\Furni\FurniEntry;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Delta polling of the catalogue (`furni()->watch()`, schema 06): one complete
 * walk by classname with `changed_since`, the oldest page's `as_of` minus 300 s as the next
 * watermark, never the client clock.
 */
final class CatalogueWatchTest extends TestCase
{
    private MockTransport $transport;

    private FakeClock $clock;

    /** @var array<string, string> classname => when its entry last changed (its stamp) */
    private array $items = [];

    private function client(): Client
    {
        $this->transport = new MockTransport(fn(Request $request): Response => $this->answer($request));
        $this->clock = new FakeClock();

        return Furni::client('test-key', transport: $this->transport, clock: $this->clock, sleeper: new FakeSleeper($this->clock), profile: Profile::interactive()->with(transportRetries: 0, unavailableRetries: 0, rateLimitRetries: 0));
    }

    /** A catalogue that honours changed_since, sorts by classname and pages by offset; a page's as_of is its newest stamp. */
    private function answer(Request $request): Response
    {
        $query = MockTransport::queryOf($request);
        $template = Fixtures::data('furni@hotel=nl&limit=48&line=rare&sort=-release')[0];
        self::assertIsArray($template);
        ksort($this->items);
        $rows = [];
        foreach ($this->items as $classname => $stamp) {
            if (! isset($query['changed_since']) || $stamp > $query['changed_since']) {
                $rows[] = [$classname, $stamp];
            }
        }
        $limit = (int) ($query['limit'] ?? 50);
        $offset = isset($query['cursor']) ? (int) substr($query['cursor'], 2) : 0;
        $page = array_slice($rows, $offset, $limit);
        $next = $offset + $limit < count($rows) ? 'c-'.($offset + $limit) : null;
        $asOf = $page === [] ? '2026-09-28T09:00:00Z' : max(array_column($page, 1));

        return MockResponse::envelope(
            array_map(static fn(array $r): array => ['classname' => $r[0], 'name' => $r[0]] + $template, $page),
            MockResponse::meta([
                'hotel' => 'nl',
                'freshness' => ['as_of' => $asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 300, 'next_expected_at' => null, 'age_s' => 60],
                'availability' => $page === [] ? ['state' => 'known_empty', 'reason' => 'no-match'] : ['state' => 'available'],
                'page' => ['count' => count($page), 'limit' => $limit, 'next_cursor' => $next],
            ]),
        );
    }

    /**
     * @param iterable<FurniEntry> $entries
     *
     * @return list<string>
     */
    private static function names(iterable $entries): array
    {
        $out = [];
        foreach ($entries as $entry) {
            $out[] = $entry->classname;
        }

        return $out;
    }

    /** @return list<array<string, string>> */
    private function sentQueries(): array
    {
        return array_map(static fn(Request $r): array => MockTransport::queryOf($r), $this->transport->sent());
    }

    public function test_a_first_poll_walks_the_hotels_catalogue_and_leaves_the_stamp_minus_300_s(): void
    {
        $catalogue = $this->client()->hotel(Hotel::NL)->furni();
        $this->items = ['throne' => '2026-09-28T10:00:00Z', 'rare_parasol' => '2026-09-28T08:00:00Z'];

        $delta = $catalogue->watch()->poll();

        self::assertSame(['rare_parasol', 'throne'], self::names($delta));
        self::assertSame([['hotel' => 'nl', 'limit' => '500', 'sort' => 'classname']], $this->sentQueries());
        self::assertSame('2026-09-28T09:55:00Z', $delta->watermark->toString());
        self::assertNull($delta->since);
    }

    public function test_the_watermark_comes_from_the_oldest_page_and_the_clock_is_never_read(): void
    {
        $catalogue = $this->client()->furni();
        for ($i = 0; $i < 700; ++$i) {
            $this->items[sprintf('item_%04d', $i)] = $i < 500 ? '2026-09-28T10:00:00Z' : '2026-09-28T09:30:00Z';
        }

        $first = $catalogue->watch()->poll();
        self::assertSame([700, 2], [count($first), $first->pages]);
        self::assertSame('2026-09-28T09:25:00Z', $first->watermark->toString(), 'the older second page, minus 300 s');

        $this->items['item_0001'] = '2026-09-28T10:20:00Z';
        $this->clock->advance(7 * 86_400);
        $second = $catalogue->watch($first->watermark)->poll();
        self::assertSame('2026-09-28T09:25:00Z', $this->sentQueries()[2]['changed_since'] ?? null);
        self::assertContains('item_0001', self::names($second));
        self::assertSame(count(array_unique(self::names($second))), count($second), 'deduplicated by classname');
        self::assertSame('2026-09-28T09:25:00Z', $second->watermark->toString(), 'its older page is still stamped 09:30');
    }

    public function test_a_quiet_poll_keeps_the_watermark(): void
    {
        $catalogue = $this->client()->furni();
        $this->items = ['throne' => '2026-09-28T08:00:00Z'];

        $delta = $catalogue->watch('2026-09-28T09:55:00Z')->poll();

        self::assertTrue($delta->isEmpty());
        self::assertSame('2026-09-28T09:55:00Z', $delta->watermark->toString(), 'never earlier than where it started');
    }

    public function test_watch_keeps_catalogue_filters_and_refuses_what_it_cannot_follow(): void
    {
        $catalogue = $this->client()->hotel(Hotel::NL)->furni();

        $catalogue->filter(line: 'rare', type: FurniType::Floor)->watch()->poll();
        self::assertSame(['hotel' => 'nl', 'limit' => '500', 'line' => 'rare', 'sort' => 'classname', 'type' => 'floor'], $this->sentQueries()[0]);

        foreach ([
            'nameContains' => static fn() => $catalogue->filter(nameContains: 'troon')->watch(),
            'changedSince' => static fn() => $catalogue->filter(changedSince: '2026-09-28T09:00:00Z')->watch(),
            'a release sort' => static fn() => $catalogue->sortBy(FurniSort::ReleaseDesc)->watch(),
            'relations' => static fn() => $catalogue->with(FurniData::Names)->watch(),
            'a malformed watermark' => static fn() => $catalogue->watch('2026-09-28'),
        ] as $case => $call) {
            try {
                $call();
                self::fail("{$case} was accepted");
            } catch (InvalidArgumentException) {
                // refused before any request
            }
        }
        self::assertCount(1, $this->transport->sent());
    }
}
