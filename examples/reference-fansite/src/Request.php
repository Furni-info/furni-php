<?php

declare(strict_types=1);

namespace FurniClub;

/** The parts of an HTTP request the site uses: a path and its query string values. */
final class Request
{
    /**
     * @param array<string, string> $query only scalar values; arrays in the query string are ignored
     */
    public function __construct(
        public readonly string $path,
        public readonly array $query = [],
    ) {}

    public static function fromGlobals(): self
    {
        $uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
        $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $raw);

        return new self($path === '' ? '/' : $path, self::scalars($raw));
    }

    /** @param array<string, string> $query */
    public static function to(string $pathAndQuery, array $query = []): self
    {
        $path = (string) parse_url($pathAndQuery, PHP_URL_PATH);
        parse_str((string) parse_url($pathAndQuery, PHP_URL_QUERY), $raw);

        return new self(rawurldecode($path === '' ? '/' : $path), self::scalars($raw) + $query);
    }

    /** A trimmed, length-limited string parameter, or null when it is absent or blank. */
    public function string(string $name, int $max = 80): ?string
    {
        $value = trim($this->query[$name] ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /**
     * @param array<mixed> $raw
     *
     * @return array<string, string>
     */
    private static function scalars(array $raw): array
    {
        $out = [];
        foreach ($raw as $key => $value) {
            if (is_string($value)) {
                $out[(string) $key] = $value;
            }
        }

        return $out;
    }
}
