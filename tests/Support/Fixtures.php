<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use RuntimeException;

final class Fixtures
{
    /**
     * @return array<array-key, mixed>
     */
    public static function json(string $name): array
    {
        $path = __DIR__.'/../Fixtures/'.$name;
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException("Missing fixture {$name}");
        }
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException("Fixture {$name} is not a JSON object");
        }

        return $decoded;
    }

    /**
     * The `data` of a fixture, whether it is a bare envelope or `{status, headers, body}`.
     *
     * @return array<array-key, mixed>
     */
    public static function data(string $name): array
    {
        $fixture = self::json($name.'.json');
        $body = isset($fixture['body']) && is_array($fixture['body']) ? $fixture['body'] : $fixture;
        $data = $body['data'] ?? null;

        return is_array($data) ? $data : throw new RuntimeException("Fixture {$name} has no data array");
    }

    /**
     * A value at a dot path (`facts.dimensions.z`, `revisions.0`), for building variants.
     *
     * @param array<array-key, mixed> $data
     */
    public static function at(array $data, string $path): mixed
    {
        $value = $data;
        foreach (explode('.', $path) as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                throw new RuntimeException("No {$path} in the fixture data");
            }
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * An array value at a dot path.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    public static function arrayAt(array $data, string $path): array
    {
        $value = self::at($data, $path);

        return is_array($value) ? $value : throw new RuntimeException("{$path} is not an array");
    }

    /**
     * A copy with the value at a dot path replaced (or removed, for `$unset`).
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    public static function with(array $data, string $path, mixed $value, bool $unset = false): array
    {
        $keys = explode('.', $path);
        $key = array_shift($keys);
        if ($keys === []) {
            if ($unset) {
                unset($data[$key]);
            } else {
                $data[$key] = $value;
            }

            return $data;
        }
        $child = $data[$key] ?? [];
        $data[$key] = self::with(is_array($child) ? $child : [], implode('.', $keys), $value, $unset);

        return $data;
    }

    public static function raw(string $name): string
    {
        $contents = file_get_contents(__DIR__.'/../Fixtures/'.$name);

        return $contents === false ? throw new RuntimeException("Missing fixture {$name}") : $contents;
    }
}
