<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/** A limited-edition offer (`shop.limited`): the offer itself, how much of it has sold, and since when it is listed. */
final readonly class ShopLimited
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ShopOffer $offer,
        /** 1 − remaining / total, as of the observation. */
        public float $soldShare,
        /** The first observation of this limited offer. */
        public DateTimeImmutable $firstSeenAt,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(ShopOffer::fromReader($r), $r->float('sold_share'), $r->timestamp('first_seen_at'), $r->data());
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
