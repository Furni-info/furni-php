<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use Closure;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockTransport;

/**
 * The furni fixtures (tests/Fixtures) with per-path overrides, for contract tests that need a
 * specific answer (an error, a synthetic edge case) on one route while the rest is served from the
 * fixtures. Overrides are keyed by the decoded path without `/v1` (e.g. `/furni/throne/names`), or
 * by path plus `?` and the decoded query for an exact request. A list of responses is served in
 * order, then the last one repeats.
 */
final class FurniServer
{
    /** @var array<string, list<Response|Closure(Request): Response>> */
    private array $overrides = [];

    private readonly MockTransport $fixtures;

    public function __construct()
    {
        $this->fixtures = MockTransport::fixtures(__DIR__.'/../Fixtures');
    }

    public function on(string $route, Response|Closure ...$responses): self
    {
        $this->overrides[$route] = array_values($responses);

        return $this;
    }

    public function transport(): MockTransport
    {
        return new MockTransport($this);
    }

    public function __invoke(Request $request): Response
    {
        $path = (string) preg_replace('#^/v\d+#', '', rawurldecode((string) parse_url($request->url, PHP_URL_PATH)));
        $query = rawurldecode((string) parse_url($request->url, PHP_URL_QUERY));
        foreach (["{$path}?{$query}", $path] as $route) {
            if (isset($this->overrides[$route])) {
                $answer = count($this->overrides[$route]) > 1 ? array_shift($this->overrides[$route]) : $this->overrides[$route][0];

                return $answer instanceof Closure ? $answer($request) : $answer;
            }
        }

        return $this->fixtures->send($request);
    }
}
