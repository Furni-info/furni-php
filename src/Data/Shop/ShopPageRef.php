<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use Furni\Hydration\Reader;

/** A page an offer is listed on: an id of one catalogue publication, and its name (null while the catalogue index is not archived). */
final readonly class ShopPageRef
{
    public function __construct(
        public int $pageId,
        public ?string $name,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->int('page_id'), $r->nullableString('name'));
    }
}
