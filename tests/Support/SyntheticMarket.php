<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;

/**
 * A synthetic NL market for delta and snapshot scenarios (never a contract example):
 *
 * - Prices: heads with a stamp, a state and a visibility flag. `changed_since` returns visible
 *   heads stamped later than it, ordered by classname and paged by offset; `meta.freshness.as_of`
 *   is the newest stamp on the page (or `$quietAsOf` on an empty page), as the API serves it.
 *   Tests change heads between polls: a restamp, an expiry that keeps the stamp, a head that
 *   becomes visible late with a stamp below one already served.
 * - The book: listings paged by offset, every page stamped with the sweep current when it was
 *   served (`$sweeps`, one per request; the last repeats), so a walk can span a rollover.
 */
final class SyntheticMarket
{
    /** @var array<string, array{as_of: string, state: string, visible: bool}> */
    public array $heads = [];

    public string $quietAsOf = '2026-09-28T10:00:00Z';

    /** @var list<string> the sweep stamp each book request is served under, in order */
    public array $sweeps = ['2026-09-28T10:08:12Z'];

    /** @var list<string> listing ids in the book */
    public array $listings = [];

    /** @var array<string, mixed>|null an availability every book page carries instead of `available` */
    public ?array $bookAvailability = null;

    /** False: the book answers `not_collected` (`grouped-entries-not-collected`), with no data and no page. */
    public bool $bookCollected = true;

    private int $bookRequests = 0;

    public function transport(): MockTransport
    {
        return new MockTransport(fn(Request $request): Response => $this->answer($request));
    }

    public function head(string $classname, string $asOf, string $state = 'priced', bool $visible = true): self
    {
        $this->heads[$classname] = ['as_of' => $asOf, 'state' => $state, 'visible' => $visible];

        return $this;
    }

    private function answer(Request $request): Response
    {
        $path = (string) parse_url($request->url, PHP_URL_PATH);
        $query = MockTransport::queryOf($request);

        return match ($path) {
            '/v1/hotels/nl/market/prices' => $this->prices($query),
            '/v1/hotels/nl/market/offers' => $this->book($query),
            default => MockResponse::problem(404, 'not-found', "SyntheticMarket serves no {$path}."),
        };
    }

    /** @param array<string, string> $query */
    private function prices(array $query): Response
    {
        $since = $query['changed_since'] ?? null;
        $rows = [];
        ksort($this->heads);
        foreach ($this->heads as $classname => $head) {
            if (! $head['visible'] || ($since !== null && $head['as_of'] <= $since) || (isset($query['state']) && $head['state'] !== $query['state'])) {
                continue;
            }
            $rows[] = self::priceRow($classname, $head['state'], $head['as_of']);
        }
        [$page, $next, $limit] = self::slice($rows, $query, 'p');
        $asOf = $page === [] ? $this->quietAsOf : max(array_map(static fn(array $r): string => $r['freshness']['as_of'], $page));

        return MockResponse::envelope($page, MockResponse::meta([
            'hotel' => 'nl',
            'freshness' => ['as_of' => $asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => null, 'next_expected_at' => null, 'age_s' => 30],
            'availability' => $page === [] ? ['state' => 'known_empty', 'reason' => 'no-priced-items-match'] : ['state' => 'available'],
            'page' => ['count' => count($page), 'limit' => $limit, 'next_cursor' => $next],
        ]));
    }

    /** @param array<string, string> $query */
    private function book(array $query): Response
    {
        $sweep = $this->sweeps[min($this->bookRequests, count($this->sweeps) - 1)];
        ++$this->bookRequests;
        if (! $this->bookCollected) {
            return MockResponse::envelope(null, MockResponse::meta(['hotel' => 'nl', 'availability' => ['state' => 'not_collected', 'reason' => 'grouped-entries-not-collected']]));
        }
        $rows = array_map(static fn(string $id): array => [
            'kind' => 'listing', 'id' => $id, 'offer_id' => $id, 'furni' => ['kind' => 'furni', 'id' => 'wf_ltdproto_act_toggle_state'], 'hotel' => 'nl',
            'price' => 40 + (int) substr($id, -2), 'serial' => (int) substr($id, -3) ?: 1, 'serial_of' => 720, 'time_left_s' => null,
            'first_seen_at' => '2026-09-20T00:00:00Z', 'last_seen_at' => $sweep, 'gaps' => 0,
        ], $this->listings);
        [$page, $next, $limit] = self::slice($rows, $query, 'b');

        return MockResponse::envelope($page, MockResponse::meta([
            'hotel' => 'nl',
            'freshness' => ['as_of' => $sweep, 'as_of_kind' => 'observed', 'cadence_class' => 'warm', 'cadence_s' => 420, 'next_expected_at' => null, 'age_s' => 60],
            'availability' => $this->bookAvailability ?? ['state' => 'available'],
            'page' => ['count' => count($page), 'limit' => $limit, 'next_cursor' => $next],
        ]));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string>      $query
     *
     * @return array{0: list<array<string, mixed>>, 1: ?string, 2: int}
     */
    private static function slice(array $rows, array $query, string $tag): array
    {
        $limit = (int) ($query['limit'] ?? 200);
        $offset = isset($query['cursor']) ? (int) substr($query['cursor'], strlen($tag) + 1) : 0;
        $page = array_slice($rows, $offset, $limit);
        $next = $offset + $limit < count($rows) ? "{$tag}-".($offset + $limit) : null;

        return [$page, $next, $limit];
    }

    /** @return array<string, mixed> */
    private static function priceRow(string $classname, string $state, string $asOf): array
    {
        $priced = $state === 'priced';

        return [
            'furni' => ['kind' => 'furni', 'id' => $classname], 'hotel' => 'nl', 'state' => $state,
            'current_price' => $priced ? 100 : null, 'average_price' => null, 'sold_count' => null,
            'open_offers' => $priced ? 3 : ($state === 'no_offers' ? 0 : null),
            'freshness' => ['as_of' => $asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => 60, 'next_expected_at' => null, 'age_s' => 30],
        ];
    }
}
