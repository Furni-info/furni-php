<?php

declare(strict_types=1);

namespace FurniClubV2\Fixtures;

use RuntimeException;

/**
 * The fixture-mode sample data (`fixtures/dataset.json`), read into plain typed arrays once.
 *
 * Everything in it is invented for offline previews. The shapes follow Furni.info's responses,
 * but no value in it is an observation.
 *
 * @phpstan-type Item array{cn: string, names: array<string, string>, desc: array<string, string>, category: string, line: ?string, type: string, rare: bool, ltd: bool, year: ?int, seen: string, rev: int, revs: int, sit: bool, stand: bool, dirs: list<int>, dims: list<float>, price: ?list<int>, upcoming: bool, onlyOn: ?list<string>, notOn: list<string>, factsUnknown: bool}
 * @phpstan-type Bundle array{code: string, names: array<string, string>, desc: array<string, string>, price: ?list<int>, inShop: bool, first: ?string, latest: ?string, items: list<array{0: string, 1: int, 2: bool}>}
 * @phpstan-type Recipe array{output: string, qty: int, table: string, ingredients: list<array{0: string, 1: int}>}
 */
final class Dataset
{
    /**
     * @param array<string, Item>                $items   by classname
     * @param array<string, Bundle>              $bundles by code
     * @param list<Recipe>                       $recipes
     * @param list<string>                       $unreadTables
     * @param array<string, array<string, int>>  $prices  hotel => classname => price
     */
    private function __construct(
        public readonly string $asOf,
        public readonly array $items,
        public readonly array $bundles,
        public readonly array $recipes,
        public readonly array $unreadTables,
        public readonly array $prices,
    ) {}

    public static function load(string $file): self
    {
        $raw = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $root = self::map($raw, 'dataset');

        $items = [];
        foreach (self::list($root['items'] ?? null, 'items') as $i => $value) {
            $row = self::map($value, "items[$i]");
            $cn = self::string($row['cn'] ?? null, "items[$i].cn");
            $items[$cn] = [
                'cn' => $cn,
                'names' => self::strings($row['names'] ?? null, "$cn.names"),
                'desc' => isset($row['desc']) ? self::strings($row['desc'], "$cn.desc") : [],
                'category' => self::string($row['category'] ?? null, "$cn.category"),
                'line' => isset($row['line']) ? self::string($row['line'], "$cn.line") : null,
                'type' => isset($row['type']) ? self::string($row['type'], "$cn.type") : 'floor',
                'rare' => ($row['rare'] ?? false) === true,
                'ltd' => ($row['ltd'] ?? false) === true,
                'year' => isset($row['year']) ? self::int($row['year'], "$cn.year") : null,
                'seen' => self::string($row['seen'] ?? null, "$cn.seen"),
                'rev' => self::int($row['rev'] ?? null, "$cn.rev"),
                'revs' => self::int($row['revs'] ?? null, "$cn.revs"),
                'sit' => ($row['sit'] ?? false) === true,
                'stand' => ($row['stand'] ?? false) === true,
                'dirs' => array_map(static fn(mixed $d): int => self::int($d, "$cn.dirs"), self::list($row['dirs'] ?? [], "$cn.dirs")),
                'dims' => array_map(static fn(mixed $d): float => is_int($d) || is_float($d) ? (float) $d : throw new RuntimeException("$cn.dims"), self::list($row['dims'] ?? [], "$cn.dims")),
                'price' => isset($row['price']) ? array_map(static fn(mixed $p): int => self::int($p, "$cn.price"), self::list($row['price'], "$cn.price")) : null,
                'upcoming' => ($row['upcoming'] ?? false) === true,
                'onlyOn' => isset($row['only_on']) ? array_map(static fn(mixed $h): string => self::string($h, "$cn.only_on"), self::list($row['only_on'], "$cn.only_on")) : null,
                'notOn' => array_map(static fn(mixed $h): string => self::string($h, "$cn.not_on"), self::list($row['not_on'] ?? [], "$cn.not_on")),
                'factsUnknown' => ($row['facts_unknown'] ?? false) === true,
            ];
        }

        $bundles = [];
        foreach (self::list($root['bundles'] ?? null, 'bundles') as $i => $value) {
            $row = self::map($value, "bundles[$i]");
            $code = self::string($row['code'] ?? null, "bundles[$i].code");
            $bundles[$code] = [
                'code' => $code,
                'names' => self::strings($row['names'] ?? null, "$code.names"),
                'desc' => isset($row['desc']) ? self::strings($row['desc'], "$code.desc") : [],
                'price' => isset($row['price']) ? array_map(static fn(mixed $p): int => self::int($p, "$code.price"), self::list($row['price'], "$code.price")) : null,
                'inShop' => ($row['in_shop'] ?? false) === true,
                'first' => isset($row['first']) ? self::string($row['first'], "$code.first") : null,
                'latest' => isset($row['latest']) ? self::string($row['latest'], "$code.latest") : null,
                'items' => array_map(static function (mixed $entry) use ($code): array {
                    $e = self::list($entry, "$code.items[]");

                    return [self::string($e[0] ?? null, "$code.items[].0"), self::int($e[1] ?? null, "$code.items[].1"), ($e[2] ?? false) === true];
                }, self::list($row['items'] ?? null, "$code.items")),
            ];
        }

        $recipes = [];
        foreach (self::list($root['recipes'] ?? null, 'recipes') as $i => $value) {
            $row = self::map($value, "recipes[$i]");
            $recipes[] = [
                'output' => self::string($row['output'] ?? null, "recipes[$i].output"),
                'qty' => self::int($row['qty'] ?? null, "recipes[$i].qty"),
                'table' => self::string($row['table'] ?? null, "recipes[$i].table"),
                'ingredients' => array_map(static function (mixed $entry) use ($i): array {
                    $e = self::list($entry, "recipes[$i].ingredients[]");

                    return [self::string($e[0] ?? null, "recipes[$i].ingredients[].0"), self::int($e[1] ?? null, "recipes[$i].ingredients[].1")];
                }, self::list($row['ingredients'] ?? null, "recipes[$i].ingredients")),
            ];
        }

        $prices = [];
        foreach (self::map($root['market_prices'] ?? [], 'market_prices') as $hotel => $byItem) {
            foreach (self::map($byItem, "market_prices.$hotel") as $cn => $price) {
                $prices[$hotel][$cn] = self::int($price, "market_prices.$hotel.$cn");
            }
        }

        return new self(
            self::string($root['as_of'] ?? null, 'as_of'),
            $items,
            $bundles,
            $recipes,
            array_map(static fn(mixed $t): string => self::string($t, 'unread_tables'), self::list($root['unread_tables'] ?? [], 'unread_tables')),
            $prices,
        );
    }

    /** @return array<string, mixed> */
    private static function map(mixed $value, string $at): array
    {
        if (! is_array($value)) {
            throw new RuntimeException("Fixture dataset: $at must be an object.");
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[(string) $k] = $v;
        }

        return $out;
    }

    /** @return list<mixed> */
    private static function list(mixed $value, string $at): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new RuntimeException("Fixture dataset: $at must be a list.");
        }

        return $value;
    }

    /** @return array<string, string> */
    private static function strings(mixed $value, string $at): array
    {
        return array_map(static fn(mixed $v): string => self::string($v, $at), self::map($value, $at));
    }

    private static function string(mixed $value, string $at): string
    {
        return is_string($value) ? $value : throw new RuntimeException("Fixture dataset: $at must be a string.");
    }

    private static function int(mixed $value, string $at): int
    {
        return is_int($value) ? $value : throw new RuntimeException("Fixture dataset: $at must be an integer.");
    }
}
