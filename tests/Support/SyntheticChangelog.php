<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use Closure;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;

/**
 * A synthetic `/meta/changelog` that behaves like the contract, for deterministic
 * pagination tests:
 *
 * - `limit` defaults to 50 and caps at 200 (400 `invalid-parameter` above it);
 * - cursors are opaque random-looking tokens, **bound to the query** that produced them: a
 *   continuation whose filters or sort differ (anything but `cursor` and `limit`) gets
 *   400 `invalid-cursor`, as does an unknown token — so exact replay is checked by the server;
 * - `next_cursor` is null on the last page; `total` only when enabled.
 *
 * Hooks shape pathological servers: `$sizer` shortens or empties pages, `$next` rewrites the
 * cursor a page returns (to build repeats and cycles).
 */
final class SyntheticChangelog
{
    /** @var array<string, array{offset: int, query: string}> */
    private array $cursors = [];

    private int $pages = 0;

    /**
     * @param list<array<string, mixed>>                   $entries newest first
     * @param (Closure(int, int): int)|null                $sizer   (page number from 1, limit) => items to return
     * @param (Closure(int, ?string): ?string)|null        $next    (page number, the real next cursor) => the one to send
     * @param array<string, string>                        $headers extra response headers
     */
    public function __construct(
        private readonly array $entries,
        public bool $total = false,
        public ?Closure $sizer = null,
        public ?Closure $next = null,
        private readonly array $headers = [],
    ) {}

    /** @return list<array<string, mixed>> */
    public static function entries(int $n): array
    {
        $kinds = ['added', 'changed', 'deprecated', 'removed'];
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $kind = $kinds[$i % 4];
            $out[] = [
                'date' => gmdate('Y-m-d', 1_790_000_000 - $i * 86_400),
                'version' => 'v1-draft.'.($n - $i),
                'kind' => $kind,
                'path' => "/synthetic/{$i}",
                'summary' => "Synthetic entry {$i}.",
                'breaking' => $kind === 'removed',
                'sunset_at' => $kind === 'deprecated' ? gmdate('Y-m-d\TH:i:s\Z', 1_800_000_000 + $i) : null,
            ];
        }

        return $out;
    }

    public function transport(): MockTransport
    {
        return new MockTransport($this);
    }

    public function __invoke(Request $request): Response
    {
        $query = MockTransport::queryOf($request);
        $limit = (int) ($query['limit'] ?? 50);
        if ($limit < 1 || $limit > 200) {
            return MockResponse::problem(400, 'invalid-parameter', 'limit must be between 1 and 200.');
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

        $matching = array_values(array_filter($this->entries, static fn(array $e): bool => (! isset($query['kind']) || $e['kind'] === $query['kind'])
            && (! isset($query['path']) || str_starts_with((string) $e['path'], $query['path']))
            && (! isset($query['since']) || $e['date'] >= $query['since'])));

        $page = ++$this->pages;
        $size = $this->sizer === null ? $limit : min($limit, ($this->sizer)($page, $limit));
        $items = array_slice($matching, $offset, $size);
        $nextOffset = $offset + $size;
        $next = $nextOffset < count($matching) ? $this->mint($nextOffset, $binding) : null;
        if ($this->next !== null) {
            $next = ($this->next)($page, $next);
        }

        $meta = MockResponse::meta(['page' => ['count' => count($items), 'limit' => $limit, 'next_cursor' => $next] + ($this->total ? ['total' => count($matching)] : [])]);
        if ($matching === []) {
            $meta['availability'] = ['state' => 'known_empty', 'reason' => 'no-match'];
        }

        return MockResponse::json(200, ['data' => $items, 'meta' => $meta], [
            'Cache-Control' => 'public, max-age=900',
            'ETag' => 'W/"c-'.md5((string) json_encode([$items, $next])).'"',
            'Vary' => 'Accept',
            'X-RateLimit-Cost' => '0',
            ...$this->headers,
        ]);
    }

    /** The last cursor minted for a page starting at this offset (for building repeats). */
    public function cursorAt(int $offset): ?string
    {
        foreach ($this->cursors as $token => $cursor) {
            if ($cursor['offset'] === $offset) {
                return $token;
            }
        }

        return null;
    }

    private function mint(int $offset, string $binding): string
    {
        // Opaque on purpose: nothing in it may be parsed by the SDK.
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
