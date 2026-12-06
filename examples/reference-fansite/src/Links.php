<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Hotel;

/**
 * Builds every internal link, so the visitor's hotel travels with them.
 *
 * - Every link carries `hotel`, even the default one, so a copied URL shows the same hotel.
 * - Switching hotel keeps the page and its filters but drops `cursor`: a cursor belongs to one
 *   exact query, and the hotel is part of that query.
 */
final class Links
{
    public function __construct(
        public readonly Hotel $hotel,
        private readonly Request $current,
    ) {}

    /** @param array<string, string|int|null> $query null values are left out */
    public function to(string $path, array $query = []): string
    {
        $query = array_filter(['hotel' => $this->hotel->value] + $query, static fn(string|int|null $v): bool => $v !== null && $v !== '');

        return self::path($path).'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function furni(string $classname): string
    {
        return $this->to('/furni/'.rawurlencode($classname));
    }

    public function bundle(string $code): string
    {
        return $this->to('/bundles/'.rawurlencode($code));
    }

    public function table(string $classname): string
    {
        return $this->to('/crafting/tables/'.rawurlencode($classname));
    }

    public function recipe(string $output): string
    {
        return $this->to('/crafting/recipes/'.rawurlencode($output));
    }

    /**
     * The current page for another hotel: the same path and filters, without the cursor.
     *
     * @return array{path: string, query: array<string, string>} for a GET form (the hotel select supplies `hotel`)
     */
    public function hotelSwitch(): array
    {
        return ['path' => self::path($this->current->path), 'query' => array_diff_key($this->current->query, ['hotel' => true, 'cursor' => true])];
    }

    /**
     * The current page with some parameters changed; unless asked to keep it, the cursor is dropped.
     *
     * @param array<string, string|int|null> $changes
     */
    public function current(array $changes, bool $keepCursor = false): string
    {
        $query = array_diff_key($this->current->query, ['hotel' => true] + ($keepCursor ? [] : ['cursor' => true]));

        return $this->to($this->current->path, array_merge($query, $changes));
    }

    /** Encodes each path segment; accepts decoded paths. */
    private static function path(string $path): string
    {
        return implode('/', array_map(static fn(string $s): string => rawurlencode(rawurldecode($s)), explode('/', $path)));
    }
}
