<?php

declare(strict_types=1);

namespace Furni\Tests\Support\Synthetic;

use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\SyntheticChangelog;

/**
 * A synthetic server: the changelog root ({@see SyntheticChangelog}) plus the synthetic relation
 * endpoints, with per-entity behaviour for failure and continuation tests.
 */
final class SyntheticWorld
{
    /** @var array<int, int> entity number => HTTP status to answer on /notes (e.g. 503, 404) */
    public array $notesStatus = [];

    /** @var array<int, true> entity numbers whose /notes answers data: null (not_collected) */
    public array $notesNull = [];

    /** @var array<int, int> entity number => how many parts it has (default 2) */
    public array $parts = [];

    /** Publish meta.page.total on parts pages (an authoritative count). */
    public bool $partsTotal = false;

    /** Make every parts page point back to the first page's cursor (a cycle). */
    public bool $partsCycle = false;

    /** Continuation pages of parts answer data: null (not_collected), making the relation incomplete. */
    public bool $partsContinuationNull = false;

    /** Parts pages carry no meta.page at all (a contract violation). */
    public bool $partsNoPageMeta = false;

    /** Cache-Control on relation responses. */
    public string $cacheControl = 'public, max-age=300';

    public function __construct(public SyntheticChangelog $changelog) {}

    public static function entries(int $n): self
    {
        return new self(new SyntheticChangelog(SyntheticChangelog::entries($n)));
    }

    public function transport(): MockTransport
    {
        return new MockTransport($this);
    }

    public function __invoke(Request $request): Response
    {
        $path = (string) parse_url($request->url, PHP_URL_PATH);
        $query = MockTransport::queryOf($request);
        if (str_ends_with($path, '/meta/changelog')) {
            return ($this->changelog)($request);
        }
        if (preg_match('#/synthetic/(\d+)/(notes|badge|parts)$#', $path, $m) !== 1) {
            return MockResponse::problem(404, 'not-found', "No synthetic route {$path}.");
        }
        $n = (int) $m[1];
        $headers = ['Cache-Control' => $this->cacheControl, 'ETag' => 'W/"c-'.md5($request->url).'"', 'X-RateLimit-Cost' => '1', 'X-Request-Id' => sprintf('01SYN%s%04d', strtoupper($m[2]), $n)];

        if ($m[2] === 'parts') {
            return $this->parts($n, $query, $headers);
        }
        if (isset($this->notesStatus[$n])) {
            return MockResponse::problem($this->notesStatus[$n], $this->notesStatus[$n] === 404 ? 'not-found' : 'temporarily-unavailable', "Synthetic failure for {$n}.", [], ['X-Request-Id' => sprintf('01SYNFAIL%04d', $n)]);
        }
        if (isset($this->notesNull[$n])) {
            return MockResponse::envelope(null, MockResponse::meta(['availability' => ['state' => 'not_collected', 'reason' => 'synthetic-not-collected']]), $headers);
        }

        return MockResponse::envelope(['n' => $n, 'text' => "{$m[2]} for {$n}", 'hotel' => $query['hotel'] ?? null], null, $headers);
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers
     */
    private function parts(int $n, array $query, array $headers): Response
    {
        $count = $this->parts[$n] ?? 2;
        $limit = (int) ($query['limit'] ?? SyntheticRelations::PARTS_PER_PAGE);
        $offset = isset($query['cursor']) ? (int) substr($query['cursor'], strlen("p{$n}-")) : 0;
        $items = [];
        for ($i = $offset; $i < min($count, $offset + $limit); $i++) {
            $items[] = "part {$n}.{$i}";
        }
        $next = $offset + $limit < $count ? "p{$n}-".($offset + $limit) : null;
        if ($this->partsCycle && $next !== null && $offset > 0) {
            $next = "p{$n}-".$limit; // points back to the second page, already followed
        }
        $page = ['count' => count($items), 'limit' => $limit, 'next_cursor' => $next] + ($this->partsTotal ? ['total' => $count] : []);
        if ($this->partsContinuationNull && $offset > 0) {
            return MockResponse::json(200, ['data' => null, 'meta' => MockResponse::meta(['availability' => ['state' => 'not_collected', 'reason' => 'synthetic-page-missing']])], ['X-Request-Id' => "01SYNMISSING{$n}"] + $headers);
        }
        if ($this->partsNoPageMeta) {
            return MockResponse::json(200, ['data' => $items, 'meta' => MockResponse::meta()], $headers);
        }

        return MockResponse::json(200, ['data' => $items, 'meta' => MockResponse::meta(['page' => $page])], $headers);
    }
}
