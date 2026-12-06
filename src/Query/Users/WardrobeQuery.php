<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\WardrobeItem;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Page;
use Furni\WardrobeSort;

/**
 * `->users()->item($id)->wardrobe()`: everything the user was seen wearing, with first sightings. A
 * ledger: items since sold stay listed. `PrivateProfileException` for a private user.
 *
 * Page sizes 1–500 (default 100). Cost 1 per request.
 *
 * @extends PaginatedQuery<WardrobeItem>
 */
final class WardrobeQuery extends PaginatedQuery
{
    /**
     * Narrows the list; calls merge, null means "not set".
     *
     * @param string|null $part    a figure part type, two letters (`ch`, `hr`, …)
     * @param bool|null   $wornNow only what is in the current figure, or only what is not
     */
    public function filter(?string $part = null, ?bool $wornNow = null): static
    {
        return $this->filtered(['part' => $part, 'worn_now' => $wornNow]);
    }

    /** Orders the list: `WardrobeSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(WardrobeSort|string $sort): static
    {
        $wire = $sort instanceof WardrobeSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('users.wardrobe'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** At most `n` rows: offers `list()`. */
    public function take(int $n): BoundedWardrobeQuery
    {
        return new BoundedWardrobeQuery($this->context, $this->bounded($n));
    }

    /**
     * Exactly one page (one request).
     *
     * @param int|null    $limit  1–500; omitted: the server's default (100)
     * @param string|null $cursor a `nextCursor` from a page of this same query, unchanged; null for the first page
     *
     * @return Page<WardrobeItem>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every row, lazily, 500 per request as you iterate.
     *
     * @return Stream<WardrobeItem>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first row, or null: exactly one request with `limit=1`. */
    public function first(): ?WardrobeItem
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): WardrobeItem
    {
        return WardrobeItem::fromReader($r);
    }
}
