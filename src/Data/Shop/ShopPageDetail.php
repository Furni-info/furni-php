<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use DateTimeImmutable;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * One catalogue page with its offers (`shop.pages/{id}`), from the latest observed publication.
 * `meta()` carries the observation's age, `stale`, `page-has-no-offers` and the `page_index` group.
 */
final readonly class ShopPageDetail extends Result
{
    /**
     * @param list<ShopOffer>         $offers
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        /** The page, without children. */
        public ShopPage $page,
        public DateTimeImmutable $publicationObservedAt,
        public array $offers,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(ShopPage::fromReader($r->object('page')), $r->timestamp('publication_observed_at'), $r->listOf('offers', ShopOffer::fromReader(...)), $r->data(), $context);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
