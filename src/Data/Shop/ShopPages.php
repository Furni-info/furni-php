<?php

declare(strict_types=1);

namespace Furni\Data\Shop;

use DateTimeImmutable;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * The catalogue page tree (`shop.pages`), nested, or flat with `parentId` (always flat while the
 * index is not archived). `meta()` says how old the observation is (`freshness`), whether it is
 * overdue (`stale`, `shop-observation-overdue`) and why the names are missing
 * (`availability->group('page_index')`).
 */
final readonly class ShopPages extends Result
{
    /**
     * @param list<ShopPage>          $pages
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public Hotel $hotel,
        /** The publication these page ids belong to. */
        public DateTimeImmutable $publicationObservedAt,
        public array $pages,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self($r->enum('hotel', Hotel::class), $r->timestamp('publication_observed_at'), $r->listOf('pages', ShopPage::fromReader(...)), $r->data(), $context);
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
