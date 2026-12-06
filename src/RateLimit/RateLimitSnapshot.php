<?php

declare(strict_types=1);

namespace Furni\RateLimit;

use DateTimeImmutable;
use DateTimeZone;
use Furni\Http\Headers;

/**
 * What one response said about rate limits.
 *
 * **Authority.** Keyed Furni.info data is publicly cacheable, so a response served by a shared
 * cache may carry the rate headers of *whichever request filled the cache*. A
 * response with `Age > 0` came from such a cache, so its rate headers are marked
 * non-authoritative. `/meta/quota` is always the source of truth.
 */
final readonly class RateLimitSnapshot
{
    /**
     * @param array<string, RateLimitLayer> $layers keyed by layer name, in the server's order
     */
    public function __construct(
        public array $layers,
        public ?int $cost,
        public ?LegacyDailyLimit $legacyDaily,
        public bool $degraded,
        public bool $authoritative,
        public DateTimeImmutable $observedAt,
    ) {}

    /** @param DateTimeImmutable|null $sentAt when the request was dispatched (for out-of-order merging) */
    public static function fromHeaders(Headers $headers, DateTimeImmutable $observedAt, ?DateTimeImmutable $sentAt = null): self
    {
        /** @var array<string, array{limit: ?int, window: ?int, remaining: ?int, reset: ?int, extra: array<string, int|float|string|bool>}> $merged */
        $merged = [];
        foreach (StructuredFieldList::parse($headers->get('RateLimit-Policy')) as $member) {
            $p = $member['params'];
            $merged[$member['name']] = [
                'limit' => self::int($p['q'] ?? null),
                'window' => self::int($p['w'] ?? null),
                'remaining' => $merged[$member['name']]['remaining'] ?? null,
                'reset' => $merged[$member['name']]['reset'] ?? null,
                'extra' => array_diff_key($p, ['q' => true, 'w' => true]),
            ];
        }
        foreach (StructuredFieldList::parse($headers->get('RateLimit')) as $member) {
            $p = $member['params'];
            $previous = $merged[$member['name']] ?? ['limit' => null, 'window' => null, 'extra' => []];
            $merged[$member['name']] = [
                'limit' => $previous['limit'],
                'window' => $previous['window'],
                'remaining' => self::int($p['r'] ?? null),
                'reset' => self::int($p['t'] ?? null),
                'extra' => $previous['extra'] + array_diff_key($p, ['r' => true, 't' => true]),
            ];
        }

        $layers = [];
        foreach ($merged as $name => $m) {
            $layers[$name] = new RateLimitLayer($name, $m['limit'], $m['window'], $m['remaining'], $m['reset'], $observedAt, $m['extra'], $sentAt);
        }

        $age = $headers->get('Age');

        return new self(
            layers: $layers,
            cost: self::headerInt($headers, 'X-RateLimit-Cost'),
            legacyDaily: self::legacy($headers),
            degraded: strtolower(trim((string) $headers->get('X-RateLimit-Degraded'))) === 'true',
            authoritative: $age === null || ! ctype_digit(trim($age)) || (int) trim($age) === 0,
            observedAt: $observedAt,
        );
    }

    public function layer(string $name): ?RateLimitLayer
    {
        return $this->layers[$name] ?? null;
    }

    /** Whether the response described any rate limit at all (keyless responses only carry a cost). */
    public function hasLimits(): bool
    {
        return $this->layers !== [] || $this->legacyDaily !== null;
    }

    private static function legacy(Headers $headers): ?LegacyDailyLimit
    {
        $limit = self::headerInt($headers, 'X-RateLimit-Limit');
        $remaining = self::headerInt($headers, 'X-RateLimit-Remaining');
        $reset = self::headerInt($headers, 'X-RateLimit-Reset');
        if ($limit === null && $remaining === null && $reset === null) {
            return null;
        }

        return new LegacyDailyLimit(
            $limit,
            $remaining,
            $reset === null ? null : (new DateTimeImmutable('@'.$reset))->setTimezone(new DateTimeZone('UTC')),
        );
    }

    private static function headerInt(Headers $headers, string $name): ?int
    {
        $value = $headers->get($name);

        return $value !== null && preg_match('/^\s*\d{1,15}\s*$/', $value) === 1 ? (int) trim($value) : null;
    }

    private static function int(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value : null;
    }
}
