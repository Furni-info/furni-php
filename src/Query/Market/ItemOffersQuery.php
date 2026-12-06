<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use Furni\Data\Market\MarketEntry;
use Furni\Hydration\Reader;
use Furni\ItemOfferSort;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Market\ItemBook;
use Furni\Results\Page;

/**
 * `$client->hotel(Hotel::NL)->furni()->item('throne')->market()->offers()`: one item's open book on
 * the context's hotel, cheapest first. It needs a hotel context; without one the terminal throws
 * `HotelContextRequiredException` before any request.
 *
 * ```php
 * $book = $nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->offers()->sortBy(ItemOfferSort::Serial)->get();
 * $book->limitedEdition;   // true: the entries are listings with serials
 * $book->offerCount;       // listings at the latest sweep, or null when a group count is not current
 * ```
 *
 * An ordinary item's book is groups and cannot be sorted by serial (the server answers
 * `InvalidParameterException`). Until the source holds grouped variants, an ordinary item answers
 * `not_collected` (`DataUnavailableException`, reason `GroupedEntriesNotCollected`).
 * Page sizes 1–500 (default 100). Cost 1 per request.
 *
 * @extends PaginatedQuery<MarketEntry>
 */
final class ItemOffersQuery extends PaginatedQuery
{
    /** Orders the book: `ItemOfferSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(ItemOfferSort|string $sort): static
    {
        $wire = $sort instanceof ItemOfferSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('furni.market.offers'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * The complete book: every page at 500 (almost always one request). A continuation that
     * serves no data fails with `DataUnavailableException`; a partial book is never returned as the whole.
     *
     * @throws \Furni\Exceptions\NotFoundException when the item does not exist
     */
    public function get(): ItemBook
    {
        return $this->completely(ItemBook::fromPages(...));
    }

    /**
     * Exactly one page of entries.
     *
     * @param int|null $limit 1–500; omitted: the server's default (100)
     *
     * @return Page<MarketEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /**
     * Every entry, lazily, 500 per request.
     *
     * @return Stream<MarketEntry>
     */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    /** The first entry (the cheapest, by default), or null: one request with `limit=1`. */
    public function first(): ?MarketEntry
    {
        return $this->firstItem();
    }

    protected function row(Reader $r): MarketEntry
    {
        return MarketEntry::fromReader($r);
    }
}
