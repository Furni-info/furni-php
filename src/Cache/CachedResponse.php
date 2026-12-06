<?php

declare(strict_types=1);

namespace Furni\Cache;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * One stored representation: the exact body, a small allowlist of representation headers, and
 * the SDK's own timing (all on the SDK's clock). Nothing else is persisted:
 *
 * - no request headers, so no credentials;
 * - no rate-limit headers or costs, so a stored representation can never feed old budget figures
 *   into live state or be accounted as a new charge.
 *
 * Entries serialize to plain JSON, never PHP serialization, so a shared or persistent store cannot
 * be used to inject objects. Anything malformed reads back as "no entry".
 *
 * @internal
 */
final readonly class CachedResponse
{
    /** Bumped whenever the encoding changes, so an SDK upgrade never misreads old entries. */
    public const FORMAT = 2;

    /** The only response headers ever stored (lower-case). */
    public const STORED_HEADERS = ['content-type', 'etag', 'cache-control', 'vary', 'x-request-id'];

    /**
     * @param array<string, string> $headers lower-cased name => value, from STORED_HEADERS only
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
        public string $url,
        public ?string $operation,
        /** When this app first stored this representation. */
        public DateTimeImmutable $storedAt,
        /** When the response that last confirmed it (the 200 that delivered it, or the latest 304) was received. */
        public DateTimeImmutable $validatedAt,
        public DateTimeImmutable $freshUntil,
        /** Until when it is kept after going stale, so its ETag can still earn a 304. */
        public DateTimeImmutable $retainUntil,
        /** RFC 9111 section 4.2.3 `corrected_initial_age` of that response, in seconds. */
        public float $initialAgeSeconds = 0.0,
    ) {}

    public function etag(): ?string
    {
        $etag = $this->headers['etag'] ?? null;

        return $etag === null || trim($etag) === '' ? null : $etag;
    }

    public function isFresh(DateTimeImmutable $now): bool
    {
        return $now < $this->freshUntil;
    }

    public function isRetained(DateTimeImmutable $now): bool
    {
        return $now < $this->retainUntil;
    }

    /**
     * RFC 9111 section 4.2.3 `current_age`: the corrected initial age plus the time resident here, in
     * whole seconds (rounded down, as `Age` is sent).
     */
    public function ageSeconds(DateTimeImmutable $now): int
    {
        return (int) floor($this->initialAgeSeconds + max(0.0, CachePolicy::seconds($now) - CachePolicy::seconds($this->validatedAt)));
    }

    public function toJson(): string
    {
        return (string) json_encode([
            'format' => self::FORMAT,
            'status' => $this->status,
            'headers' => $this->headers,
            'body' => base64_encode($this->body),
            'url' => $this->url,
            'operation' => $this->operation,
            'stored_at' => self::formatDate($this->storedAt),
            'validated_at' => self::formatDate($this->validatedAt),
            'fresh_until' => self::formatDate($this->freshUntil),
            'retain_until' => self::formatDate($this->retainUntil),
            'initial_age' => $this->initialAgeSeconds,
        ], JSON_UNESCAPED_SLASHES);
    }

    /** Null for anything malformed or from another format: a bad entry is a miss, never an error. */
    public static function fromJson(string $json): ?self
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT) {
            return null;
        }
        $status = $data['status'] ?? null;
        $headers = $data['headers'] ?? null;
        $body = is_string($data['body'] ?? null) ? base64_decode($data['body'], true) : false;
        $url = $data['url'] ?? null;
        $operation = $data['operation'] ?? null;
        $age = $data['initial_age'] ?? null;
        $age = is_int($age) ? (float) $age : $age;
        if (! is_int($status) || ! is_array($headers) || $body === false || ! is_string($url)
            || ! ($operation === null || is_string($operation)) || ! is_float($age) || $age < 0) {
            return null;
        }
        $clean = [];
        foreach ($headers as $name => $value) {
            if (! is_string($name) || ! is_string($value) || ! in_array($name, self::STORED_HEADERS, true)) {
                return null;
            }
            $clean[$name] = $value;
        }
        $storedAt = self::parseDate($data['stored_at'] ?? null);
        $validatedAt = self::parseDate($data['validated_at'] ?? null);
        $freshUntil = self::parseDate($data['fresh_until'] ?? null);
        $retainUntil = self::parseDate($data['retain_until'] ?? null);
        if ($storedAt === null || $validatedAt === null || $freshUntil === null || $retainUntil === null) {
            return null;
        }

        return new self($status, $clean, $body, $url, $operation, $storedAt, $validatedAt, $freshUntil, $retainUntil, $age);
    }

    private static function formatDate(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    private static function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?Z$/', $value) !== 1) {
            return null;
        }
        try {
            return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }
}
