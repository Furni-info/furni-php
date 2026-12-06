<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Client;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * Base for DX specs: a client wired to canned fixture responses, the way a fansite's own test suite
 * would wire it. The assertion helpers are test-harness vocabulary, not SDK API.
 */
abstract class FansiteTestCase extends TestCase
{
    protected MockTransport $transport;

    protected Client $furni;

    protected function fansite(): Client
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../Fixtures');
        $clock = new FakeClock();
        $this->furni = Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock));

        return $this->furni;
    }

    /** A fansite client on a scripted server (e.g. a synthetic paginated collection) instead of fixtures. */
    protected function fansiteWith(callable $server): Client
    {
        $this->transport = new MockTransport($server);
        $clock = new FakeClock();
        $this->furni = Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock));

        return $this->furni;
    }

    protected function pending(string $milestone): void
    {
        $this->markTestSkipped("DX spec pending {$milestone}: freezes public syntax; see tests/DX/README.md");
    }

    /** @param array<string, string> $params every given parameter must be present with this value */
    protected function assertSent(string $operation, array $params = []): void
    {
        foreach ($this->transport->sentFor($operation) as $request) {
            if (array_intersect_assoc($params, MockTransport::queryOf($request) + self::pathParams($request)) == $params) {
                $this->addToAssertionCount(1);

                return;
            }
        }
        self::fail(sprintf('No %s request with %s was sent. Sent: %s', $operation, json_encode($params), json_encode(array_map(static fn(Request $r): string => $r->url, $this->transport->sent()))));
    }

    protected function assertNotSent(string $operation): void
    {
        self::assertSame([], $this->transport->sentFor($operation), "{$operation} should not have been requested");
    }

    protected function assertNotSentParam(string $operation, string $param): void
    {
        foreach ($this->transport->sentFor($operation) as $request) {
            self::assertArrayNotHasKey($param, MockTransport::queryOf($request), "{$operation} must not carry {$param}");
        }
    }

    protected function assertSentPath(string $path): void
    {
        foreach ($this->transport->sent() as $request) {
            if (parse_url($request->url, PHP_URL_PATH) === $path) {
                $this->addToAssertionCount(1);

                return;
            }
        }
        self::fail("No request to {$path} was sent.");
    }

    protected function assertLastHeader(string $name, ?string $value): void
    {
        self::assertSame($value, $this->transport->lastRequest()?->headers->get($name));
    }

    protected function sentOperation(int $index): ?string
    {
        return $this->transport->sent()[$index]->operation ?? null;
    }

    /** @return list<string> the values of one parameter across every request for an operation */
    protected function sentQueryValues(string $operation, string $param): array
    {
        return array_values(array_filter(array_map(
            static fn(Request $r): ?string => MockTransport::queryOf($r)[$param] ?? null,
            $this->transport->sentFor($operation),
        ), static fn(?string $v): bool => $v !== null));
    }

    /** @param list<string> $without */
    protected function sentQueryString(int $index, array $without = []): string
    {
        $query = MockTransport::queryOf($this->transport->sent()[$index]);

        return http_build_query(array_diff_key($query, array_flip($without)));
    }

    /** @return array<string, string> */
    private static function pathParams(Request $request): array
    {
        // Path parameters of furni-scoped operations, for assertSent(): /furni/{cn}/… → classname.
        $path = rawurldecode((string) parse_url($request->url, PHP_URL_PATH));

        return preg_match('#/furni/([^/]+)#', $path, $m) === 1 && ! in_array($m[1], ['search', 'resolve', 'upcoming', 'lines', 'categories'], true)
            ? ['classname' => $m[1]]
            : [];
    }
}
