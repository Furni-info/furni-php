<?php

declare(strict_types=1);

namespace Furni\Http;

use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

/**
 * An immutable, case-insensitive HTTP header collection. Each name keeps the spelling it was
 * first given; lookups ignore case.
 *
 * @implements IteratorAggregate<string, list<string>>
 */
final class Headers implements Countable, IteratorAggregate
{
    /** Headers whose values are shown in dumps: protocol metadata, never credentials. */
    private const DUMPABLE = [
        'accept', 'accept-encoding', 'user-agent', 'content-type', 'content-length', 'content-encoding',
        'cache-control', 'etag', 'if-none-match', 'vary', 'age', 'date', 'expires', 'location', 'retry-after',
        'x-request-id', 'server', 'cf-ray', 'cf-cache-status', 'transfer-encoding', 'connection',
    ];

    /** @var array<string, array{name: string, values: list<string>}> keyed by lower-cased name */
    private array $headers = [];

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(array $headers = [])
    {
        foreach ($headers as $name => $value) {
            $this->headers = self::put($this->headers, (string) $name, is_array($value) ? $value : [$value]);
        }
    }

    public function has(string $name): bool
    {
        return isset($this->headers[strtolower($name)]);
    }

    /** The header's values joined with ", " (RFC 9110 section 5.3), or null when absent. */
    public function get(string $name): ?string
    {
        $values = $this->values($name);

        return $values === [] ? null : implode(', ', $values);
    }

    /** @return list<string> */
    public function values(string $name): array
    {
        return $this->headers[strtolower($name)]['values'] ?? [];
    }

    /**
     * A comma-separated list header (such as `Vary`) as lower-cased tokens. Proxies may append
     * their own tokens, so list headers must never be compared as whole strings.
     *
     * @return list<string>
     */
    public function tokens(string $name): array
    {
        $tokens = [];
        foreach ($this->values($name) as $value) {
            foreach (explode(',', $value) as $token) {
                $token = strtolower(trim($token));
                if ($token !== '') {
                    $tokens[] = $token;
                }
            }
        }

        return $tokens;
    }

    public function with(string $name, string $value): self
    {
        $clone = clone $this;
        unset($clone->headers[strtolower($name)]);
        $clone->headers = self::put($clone->headers, $name, [$value]);

        return $clone;
    }

    public function without(string $name): self
    {
        $clone = clone $this;
        unset($clone->headers[strtolower($name)]);

        return $clone;
    }

    /** @return array<string, list<string>> original-case name => values */
    public function all(): array
    {
        $out = [];
        foreach ($this->headers as $header) {
            $out[$header['name']] = $header['values'];
        }

        return $out;
    }

    /**
     * Dumps are default-deny: only protocol headers the SDK knows to be harmless show their values;
     * every other value (Authorization, cookies, headers configured with `headers:` for a private
     * perimeter, …) is shown as "[redacted]". Names are always shown.
     *
     * @return array<string, list<string>>
     */
    public function __debugInfo(): array
    {
        $all = $this->all();
        foreach (array_keys($all) as $name) {
            if (! self::isSafeToDump($name)) {
                $all[$name] = ['[redacted]'];
            }
        }

        return $all;
    }

    /** Whether a header's value may appear in dumps, logs and diagnostic reports. */
    public static function isSafeToDump(string $name): bool
    {
        $name = strtolower($name);

        return in_array($name, self::DUMPABLE, true)
            || str_starts_with($name, 'ratelimit')
            || str_starts_with($name, 'x-ratelimit-');
    }

    public function count(): int
    {
        return count($this->headers);
    }

    public function getIterator(): Traversable
    {
        yield from $this->all();
    }

    /**
     * @param array<string, array{name: string, values: list<string>}> $headers
     * @param array<array-key, mixed> $values
     *
     * @return array<string, array{name: string, values: list<string>}>
     */
    private static function put(array $headers, string $name, array $values): array
    {
        if (preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid HTTP header name.', $name));
        }
        $key = strtolower($name);
        foreach ($values as $value) {
            if (! is_string($value) || preg_match('/[\r\n\0]/', $value) === 1) {
                throw new InvalidArgumentException(sprintf('Header "%s" has an invalid value.', $name));
            }
            $headers[$key] ??= ['name' => $name, 'values' => []];
            $headers[$key]['values'][] = $value;
        }

        return $headers;
    }
}
