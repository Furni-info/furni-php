<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use Furni\Hydration\Reader;

/**
 * A catalogue page as last observed. `pageId` belongs to one publication: the game renumbers pages
 * when it republishes (about every other day), so keep it together with
 * `ShopPages::$publicationObservedAt`.
 *
 * `name`, `parentId`, `icon`, `order` and `children` form the `page_index` group: all null while
 * the publication's catalogue index is not archived (`meta()->availability->group('page_index')`
 * says so). `children` is also null on the flat list and on a page's detail.
 */
final readonly class ShopPage
{
    /**
     * @param list<ShopPage>|null     $children
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public int $pageId,
        public ?int $parentId,
        public ?string $name,
        /** The game's page layout type. */
        public string $layout,
        public ?int $icon,
        /** Position among its siblings. */
        public ?int $order,
        /** Offers listed on this page; an offer on several pages counts on each. */
        public int $offerCount,
        public ?array $children,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            pageId: $r->int('page_id'),
            parentId: $r->nullableInt('parent_id'),
            name: $r->nullableString('name'),
            layout: $r->string('layout'),
            icon: $r->nullableInt('icon'),
            order: $r->nullableInt('order'),
            offerCount: $r->int('offer_count'),
            children: $r->has('children') ? $r->listOf('children', self::fromReader(...)) : null,
            raw: $r->data(),
        );
    }

    /** Whether the catalogue index of this page's publication is archived (its name, parent and order are known). */
    public function isIndexed(): bool
    {
        return $this->name !== null;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
