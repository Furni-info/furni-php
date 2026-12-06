<?php

declare(strict_types=1);

namespace Furni\RateLimit;

/**
 * A lenient reader for RFC 8941 structured-field *lists* of the shape Furni.info sends:
 *
 *     RateLimit-Policy: "burst";q=120;w=15, "daily";q=250000;w=86400
 *     RateLimit:        "burst";r=118;t=1, "daily";r=249797;t=43210
 *
 * The grammar is not frozen in the public contract (it lives only in the implementation;
 * item 1), so this parser never throws: members it cannot read are skipped, and unknown
 * parameters are kept so newer servers cannot break older SDKs.
 *
 * @internal
 */
final class StructuredFieldList
{
    /**
     * @return list<array{name: string, params: array<string, int|float|string|bool>}>
     */
    public static function parse(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $members = [];
        foreach (self::splitOutsideQuotes($value, ',') as $raw) {
            $member = self::member(trim($raw));
            if ($member !== null) {
                $members[] = $member;
            }
        }

        return $members;
    }

    /**
     * @return array{name: string, params: array<string, int|float|string|bool>}|null
     */
    private static function member(string $raw): ?array
    {
        if ($raw === '') {
            return null;
        }
        $parts = self::splitOutsideQuotes($raw, ';');
        $name = self::bareItem(trim(array_shift($parts) ?? ''));
        if (! is_string($name) || $name === '') {
            return null;
        }

        $params = [];
        foreach ($parts as $part) {
            $kv = explode('=', trim($part), 2);
            $key = strtolower(trim($kv[0]));
            if ($key === '' || preg_match('/^[a-z*][a-z0-9_.*-]*$/', $key) !== 1) {
                continue;
            }
            $params[$key] = count($kv) === 1 ? true : (self::bareItem(trim($kv[1])) ?? trim($kv[1]));
        }

        return ['name' => $name, 'params' => $params];
    }

    private static function bareItem(string $raw): int|float|string|bool|null
    {
        if ($raw === '') {
            return null;
        }
        if ($raw[0] === '"') {
            return preg_match('/^"((?:[^"\\\\]|\\\\.)*)"$/', $raw, $m) === 1 ? stripslashes($m[1]) : null;
        }
        if (preg_match('/^-?\d{1,15}$/', $raw) === 1) {
            return (int) $raw;
        }
        if (preg_match('/^-?\d{1,12}\.\d{1,3}$/', $raw) === 1) {
            return (float) $raw;
        }
        if ($raw === '?1' || $raw === '?0') {
            return $raw === '?1';
        }

        // A token (unquoted names are tolerated).
        return preg_match('/^[A-Za-z*][A-Za-z0-9!#$%&\'*+.^_`|~:\/-]*$/', $raw) === 1 ? $raw : null;
    }

    /**
     * @return list<string>
     */
    private static function splitOutsideQuotes(string $value, string $separator): array
    {
        $parts = [];
        $current = '';
        $quoted = false;
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];
            if ($char === '\\' && $quoted && $i + 1 < $length) {
                $current .= $char.$value[++$i];

                continue;
            }
            if ($char === '"') {
                $quoted = ! $quoted;
            }
            if ($char === $separator && ! $quoted) {
                $parts[] = $current;
                $current = '';

                continue;
            }
            $current .= $char;
        }
        $parts[] = $current;

        return $parts;
    }
}
