<?php

declare(strict_types=1);

namespace Furni\Hydration;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Typed, path-aware access to a decoded JSON object, used by every model's `fromArray()`.
 *
 * - **Absence and null are equivalent** for nullable fields: the `nullable*`
 *   readers return null for both.
 * - **Required fields are strict.** A missing or mistyped required field is a contract violation
 *   and fails loudly, naming the full path (`meta.freshness.as_of`).
 * - **Unknown fields are ignored** (they stay available through each model's `raw()`), so additive
 *   API changes never break an older SDK.
 *
 * @internal
 */
final class Reader
{
    private const TIMESTAMP = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/';

    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(
        private readonly array $data,
        private readonly string $path = '',
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function of(array $data, string $path = ''): self
    {
        return new self($data, $path);
    }

    /** @return array<array-key, mixed> */
    public function data(): array
    {
        return $this->data;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data) && $this->data[$key] !== null;
    }

    public function string(string $key): string
    {
        $v = $this->required($key);

        return is_string($v) ? $v : throw HydrationException::type($this->at($key), 'a string', $v);
    }

    public function nullableString(string $key): ?string
    {
        $v = $this->data[$key] ?? null;

        return $v === null || is_string($v) ? $v : throw HydrationException::type($this->at($key), 'a string or null', $v);
    }

    public function int(string $key): int
    {
        $v = $this->required($key);

        return is_int($v) ? $v : throw HydrationException::type($this->at($key), 'an integer', $v);
    }

    public function nullableInt(string $key): ?int
    {
        $v = $this->data[$key] ?? null;

        return $v === null || is_int($v) ? $v : throw HydrationException::type($this->at($key), 'an integer or null', $v);
    }

    /** JSON numbers without a fraction decode as ints; both are accepted as a float. */
    public function float(string $key): float
    {
        $v = $this->required($key);

        return is_int($v) || is_float($v) ? (float) $v : throw HydrationException::type($this->at($key), 'a number', $v);
    }

    public function nullableFloat(string $key): ?float
    {
        $v = $this->data[$key] ?? null;

        return $v === null ? null : (is_int($v) || is_float($v) ? (float) $v : throw HydrationException::type($this->at($key), 'a number or null', $v));
    }

    public function bool(string $key): bool
    {
        $v = $this->required($key);

        return is_bool($v) ? $v : throw HydrationException::type($this->at($key), 'a boolean', $v);
    }

    /** A boolean that may be null (present-but-null and absent alike): a known unknown, e.g. `online`. */
    public function nullableBool(string $key): ?bool
    {
        return $this->has($key) ? $this->bool($key) : null;
    }

    /** A boolean that defaults when absent (e.g. `availability.complete`, default true). */
    public function boolOr(string $key, bool $default): bool
    {
        $v = $this->data[$key] ?? null;

        return $v === null ? $default : (is_bool($v) ? $v : throw HydrationException::type($this->at($key), 'a boolean', $v));
    }

    public function timestamp(string $key): DateTimeImmutable
    {
        return $this->parseTimestamp($key, $this->string($key));
    }

    public function nullableTimestamp(string $key): ?DateTimeImmutable
    {
        $v = $this->nullableString($key);

        return $v === null ? null : $this->parseTimestamp($key, $v);
    }

    /** A required `YYYY-MM-DD` date, as midnight UTC. */
    public function date(string $key): DateTimeImmutable
    {
        return $this->nullableDate($key) ?? throw HydrationException::missing($this->at($key));
    }

    /** A `YYYY-MM-DD` date, as midnight UTC. */
    public function nullableDate(string $key): ?DateTimeImmutable
    {
        $v = $this->nullableString($key);
        if ($v === null) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $v, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $v) {
            throw HydrationException::type($this->at($key), 'a YYYY-MM-DD date', $v);
        }

        return $date;
    }

    /**
     * @template E of \BackedEnum
     *
     * @param class-string<E> $enum an enum using {@see \Furni\Enums\WireEnum}
     *
     * @return E
     */
    public function enum(string $key, string $enum): \BackedEnum
    {
        return $this->toEnum($enum, $this->string($key));
    }

    /**
     * @template E of \BackedEnum
     *
     * @param class-string<E> $enum
     *
     * @return E|null
     */
    public function nullableEnum(string $key, string $enum): ?\BackedEnum
    {
        $v = $this->nullableString($key);

        return $v === null ? null : $this->toEnum($enum, $v);
    }

    public function object(string $key): self
    {
        $v = $this->required($key);

        return is_array($v) && ! array_is_list($v) || $v === []
            ? new self($v, $this->at($key))
            : throw HydrationException::type($this->at($key), 'an object', $v);
    }

    public function nullableObject(string $key): ?self
    {
        return $this->has($key) ? $this->object($key) : null;
    }

    /**
     * @return list<mixed>
     */
    public function list(string $key): array
    {
        $v = $this->required($key);

        return is_array($v) && array_is_list($v) ? $v : throw HydrationException::type($this->at($key), 'a list', $v);
    }

    /**
     * @return list<mixed>|null
     */
    public function nullableList(string $key): ?array
    {
        return $this->has($key) ? $this->list($key) : null;
    }

    /**
     * @template T
     *
     * @param callable(self): T $map
     *
     * @return list<T>
     */
    public function listOf(string $key, callable $map): array
    {
        $out = [];
        foreach ($this->list($key) as $i => $item) {
            $path = $this->at($key)."[{$i}]";
            $out[] = $map(is_array($item) ? new self($item, $path) : throw HydrationException::type($path, 'an object', $item));
        }

        return $out;
    }

    /** @return list<string> */
    public function stringList(string $key): array
    {
        return array_map(fn(mixed $v): string => is_string($v) ? $v : throw HydrationException::type($this->at($key).'[]', 'a string', $v), $this->list($key));
    }

    /**
     * A string list that may be null (present-but-null and absent alike).
     *
     * @return list<string>|null
     */
    public function nullableStringList(string $key): ?array
    {
        return $this->has($key) ? $this->stringList($key) : null;
    }

    /** @return list<int> */
    public function intList(string $key): array
    {
        return array_map(fn(mixed $v): int => is_int($v) ? $v : throw HydrationException::type($this->at($key).'[]', 'an integer', $v), $this->list($key));
    }

    /**
     * An object used as a map, e.g. `availability.groups`. Absent means empty.
     *
     * @template T
     *
     * @param callable(mixed, string): T $map receives the value and its path
     *
     * @return array<string, T>
     */
    public function mapOf(string $key, callable $map): array
    {
        $v = $this->data[$key] ?? null;
        if ($v === null) {
            return [];
        }
        if (! is_array($v) || (array_is_list($v) && $v !== [])) {
            throw HydrationException::type($this->at($key), 'an object', $v);
        }
        $out = [];
        foreach ($v as $k => $item) {
            $out[(string) $k] = $map($item, $this->at($key).'.'.$k);
        }

        return $out;
    }

    public function at(string $key): string
    {
        return $this->path === '' ? $key : "{$this->path}.{$key}";
    }

    private function required(string $key): mixed
    {
        $v = $this->data[$key] ?? null;

        return $v ?? throw HydrationException::missing($this->at($key));
    }

    private function parseTimestamp(string $key, string $value): DateTimeImmutable
    {
        if (preg_match(self::TIMESTAMP, $value) !== 1) {
            throw HydrationException::type($this->at($key), 'an RFC 3339 timestamp', $value);
        }
        try {
            return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            throw HydrationException::type($this->at($key), 'an RFC 3339 timestamp', $value);
        }
    }

    /**
     * @template E of \BackedEnum
     *
     * @param class-string<E> $enum
     *
     * @return E
     */
    private function toEnum(string $enum, string $value): \BackedEnum
    {
        /** @var E */
        return $enum::tryFrom($value) ?? $enum::from('');
    }
}
