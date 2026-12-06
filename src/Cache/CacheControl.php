<?php

declare(strict_types=1);

namespace Furni\Cache;

/**
 * A parsed `Cache-Control` response header (RFC 9111 section 5.2). Directive names are case-insensitive;
 * directive order is irrelevant (the server may reorder them). Unknown directives are ignored.
 *
 * The SDK is a *private* cache: it honours `max-age` and ignores `s-maxage` (for shared caches).
 *
 * @internal
 */
final readonly class CacheControl
{
    /**
     * @param array<string, string|true> $directives lower-cased name => value (true when valueless)
     */
    private function __construct(private array $directives) {}

    public static function parse(?string $header): self
    {
        $directives = [];
        foreach (explode(',', (string) $header) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $pair = explode('=', $part, 2);
            $name = strtolower(trim($pair[0]));
            $value = $pair[1] ?? null;
            if ($name === '' || isset($directives[$name])) {
                continue; // RFC 9111: a duplicated directive is ambiguous; the first one counts here
            }
            $directives[$name] = $value === null ? true : trim($value, " \t\"");
        }

        return new self($directives);
    }

    public function has(string $directive): bool
    {
        return isset($this->directives[strtolower($directive)]);
    }

    /** `max-age` in seconds, or null when absent or malformed. */
    public function maxAge(): ?int
    {
        $value = $this->directives['max-age'] ?? null;

        return is_string($value) && preg_match('/^\d{1,10}$/', $value) === 1 ? (int) $value : null;
    }

    public function noStore(): bool
    {
        return $this->has('no-store');
    }

    public function isPrivate(): bool
    {
        return $this->has('private');
    }

    public function noCache(): bool
    {
        return $this->has('no-cache');
    }
}
