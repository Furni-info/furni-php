<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\Page;

/**
 * `->furni()->upcoming()`: catalogue items that were never priced on any hotel and never seen in
 * the observed (NL) shop — unreleased-item discovery. Newest discovery first; the order is fixed,
 * so there is no `sortBy()`. Entries carry `discoveredAt` and `colorCount`. The endpoint publishes
 * no total.
 *
 * On a hotel context names are localized (the contract). The implementation has been
 * observed to also limit the list to that hotel's catalogue; it is not part of the contract
 *, and the SDK follows the contract.
 *
 * @extends PaginatedQuery<FurniEntry>
 */
final class UpcomingQuery extends PaginatedQuery
{
    use UpcomingRows;

    /** At most `n` entries: offers `list()`. */
    public function take(int $n): BoundedUpcomingQuery
    {
        return new BoundedUpcomingQuery($this->context, $this->bounded($n));
    }

    /**
     * @param int|null $limit 1–200; omitted: the server's default (50)
     *
     * @return Page<FurniEntry>
     */
    public function page(?int $limit = null, ?string $cursor = null): Page
    {
        return $this->onePage($limit, $cursor);
    }

    /** @return Stream<FurniEntry> */
    public function stream(): Stream
    {
        return $this->lazily();
    }

    public function first(): ?FurniEntry
    {
        return $this->firstItem();
    }
}
