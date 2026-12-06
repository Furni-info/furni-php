<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use Furni\Hydration\Reader;

/** A purchasable catalogue offer as last observed (NL). It can be listed on several pages at once. */
final readonly class ShopOffer
{
    /**
     * @param list<ShopPageRef>       $pages    at least one, by page id
     * @param list<ShopProduct>       $products
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public int $offerId,
        public array $pages,
        /** A room deal or bundle's localized title ("Oogverblindende Bos Bundel"); otherwise the item's name as the hotel localizes it; the classname when no name is held. */
        public string $name,
        public ShopPrice $price,
        /** 0 is everyone. */
        public int $clubLevel,
        public bool $isLimited,
        public ?LimitedStock $limited,
        /** Null when the game did not publish it. */
        public ?bool $canGift,
        public array $products,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $limited = $r->nullableObject('limited');

        return new self(
            offerId: $r->int('offer_id'),
            pages: $r->listOf('pages', ShopPageRef::fromReader(...)),
            name: $r->string('name'),
            price: ShopPrice::fromReader($r->object('price')),
            clubLevel: $r->int('club_level'),
            isLimited: $r->bool('is_limited'),
            limited: $limited === null ? null : LimitedStock::fromReader($limited),
            canGift: $r->has('can_gift') ? $r->bool('can_gift') : null,
            products: $r->listOf('products', ShopProduct::fromReader(...)),
            raw: $r->data(),
        );
    }

    /** Whether the offer sells several products together. */
    public function isBundle(): bool
    {
        return count($this->products) > 1;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
