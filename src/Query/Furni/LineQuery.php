<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Query\PaginatedQuery;
use Furni\Query\Stream;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\Page;

/**
 * `->furni()->line('rare')`: the items of one furniline, as catalogue entries. A page's `total` is
 * the line's item count. An unknown line is `NotFoundException`.
 *
 * On a hotel context names are localized (the contract). The implementation has been
 * observed to also limit the items to that hotel's catalogue; it is not part of the contract
 *, and the SDK follows the contract.
 *
 * @extends PaginatedQuery<FurniEntry>
 */
final class LineQuery extends PaginatedQuery
{
    use LineModifiers;

    /** At most `n` items: offers `list()`. */
    public function take(int $n): BoundedLineQuery
    {
        return new BoundedLineQuery($this->context, $this->bounded($n));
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
