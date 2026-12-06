<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;

/**
 * A **synthetic** `/furni` catalogue that behaves like the contract, for pagination, streaming and
 * enrichment tests that need hundreds of entries:
 *
 * - `limit` defaults to 50 and caps at 500 (400 `invalid-parameter` above it);
 * - opaque cursors bound to the query that produced them (a changed filter or sort, or an unknown
 *   token, is 400 `invalid-cursor`), so exact replay is checked by the server;
 * - `rare`, `type` and `line` filter; `hotel` localizes nothing here but filters membership (even
 *   entries only), as the catalogue's contract says;
 * - `/furni/{cn}/revisions` and `/furni/{cn}/names` answer for every entry (a baseline-only
 *   history; one name row), with `revisions` counted in `$revisionRequests`.
 */
final class SyntheticCatalogue
{
    /** @var array<string, array{offset: int, query: string}> */
    private array $cursors = [];

    public int $revisionRequests = 0;

    public function __construct(private readonly int $size) {}

    public function transport(): MockTransport
    {
        return new MockTransport($this);
    }

    /** @return array<string, mixed> */
    public static function summary(int $i): array
    {
        return [
            'classname' => sprintf('synthetic_%04d', $i), 'name' => "Synthetic {$i}", 'name_hotel' => 'nl',
            'type' => $i % 3 === 0 ? 'wall' : 'floor', 'category' => 'other', 'line' => $i % 2 === 0 ? 'even' : 'odd',
            'capabilities' => ['tradeable' => true, 'rare' => $i % 5 === 0, 'ltd' => false, 'nft' => false, 'is_clothing' => false],
            'release_year' => 2000 + $i % 20,
        ];
    }

    public function __invoke(Request $request): Response
    {
        $path = (string) preg_replace('#^/v1#', '', rawurldecode((string) parse_url($request->url, PHP_URL_PATH)));
        $query = MockTransport::queryOf($request);
        if (preg_match('#^/furni/([^/]+)/revisions$#', $path, $m) === 1) {
            $this->revisionRequests++;

            return self::envelope(['classname' => $m[1], 'revision_count' => 1, 'redraw_count' => 0, 'revisions' => [[
                'revision' => 1, 'timing' => ['detected_at' => '2012-12-01T00:00:00Z', 'occurred_at' => null, 'basis' => 'capture', 'earliest' => null, 'latest' => '2012-12-01T00:00:00Z'],
                'source' => 'wayback', 'changed_fields' => [],
                'state' => ['name' => null, 'description' => null, 'category' => 'other', 'line' => null, 'type' => 'floor', 'is_rare' => false, 'is_tradeable' => true],
                'assets' => ['swf_sha256' => null, 'icon_sha256' => null, 'archived' => true], 'transition' => null, 'is_baseline' => true,
            ]]], ['page' => ['count' => 1, 'limit' => (int) ($query['limit'] ?? 50), 'next_cursor' => null, 'total' => 1], 'availability' => ['state' => 'known_empty', 'reason' => 'baseline-only']]);
        }
        if (preg_match('#^/furni/([^/]+)/names$#', $path, $m) === 1) {
            return self::envelope(['classname' => $m[1], 'names' => [['hotel' => 'nl', 'furni_id' => 1, 'name' => $m[1], 'description' => null, 'observed_at' => null]]]);
        }
        if ($path !== '/furni') {
            return MockResponse::problem(404, 'not-found', "No synthetic route for {$path}.");
        }

        $limit = (int) ($query['limit'] ?? 50);
        if ($limit < 1 || $limit > 500) {
            return MockResponse::problem(400, 'invalid-parameter', 'limit must be between 1 and 500.', ['param' => 'limit']);
        }
        $binding = self::binding($query);
        $offset = 0;
        if (isset($query['cursor'])) {
            $cursor = $this->cursors[$query['cursor']] ?? null;
            if ($cursor === null || $cursor['query'] !== $binding) {
                return MockResponse::problem(400, 'invalid-cursor', 'The cursor is malformed or belongs to another query.');
            }
            $offset = $cursor['offset'];
        }

        $matching = [];
        for ($i = 0; $i < $this->size; $i++) {
            $s = self::summary($i);
            if ((isset($query['rare']) && ($query['rare'] === 'true') !== $s['capabilities']['rare'])
                || (isset($query['type']) && $query['type'] !== $s['type'])
                || (isset($query['line']) && $query['line'] !== $s['line'])
                || (isset($query['hotel']) && $i % 2 === 1)) {
                continue;
            }
            $matching[] = $s;
        }
        $items = array_slice($matching, $offset, $limit);
        $next = $offset + $limit < count($matching) ? $this->mint($offset + $limit, $binding) : null;

        return self::envelope($items, ['page' => ['count' => count($items), 'limit' => $limit, 'next_cursor' => $next, 'total' => count($matching)]]
            + ($matching === [] ? ['availability' => ['state' => 'known_empty', 'reason' => 'no-match']] : []));
    }

    /** @param array<string, mixed> $meta */
    private static function envelope(mixed $data, array $meta = []): Response
    {
        return MockResponse::json(200, ['data' => $data, 'meta' => MockResponse::meta($meta)], [
            'Cache-Control' => 'public, max-age=3600',
            'ETag' => 'W/"m-'.md5((string) json_encode($data)).'"',
            'X-RateLimit-Cost' => '1',
        ]);
    }

    private function mint(int $offset, string $binding): string
    {
        $token = 'eyJ'.substr(hash('sha256', "{$binding}#{$offset}"), 0, 24);
        $this->cursors[$token] = ['offset' => $offset, 'query' => $binding];

        return $token;
    }

    /** @param array<string, string> $query */
    private static function binding(array $query): string
    {
        unset($query['cursor'], $query['limit']);
        ksort($query);

        return http_build_query($query);
    }
}
