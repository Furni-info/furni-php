<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Data\Market\PriceHead;
use Furni\Hydration\Reader;

/**
 * An item that resembles another (`->item($cn)->similar()`), in the server's order.
 *
 * `reasons` says why, in this fixed order: `same_line`, `same_category`, `price_band`, `co_listed`,
 * `same_release` (both items have the same `release_year` estimate, so it carries that field's caveat). `score` (0–1) is the sum of the weights of the reasons earned. `price` is the item's
 * price head on the requested hotel; null without a hotel context or when the item has no head there.
 *
 * @since 1.0.0-beta.2
 */
final readonly class SimilarItem
{
    /**
     * @param list<string> $reasons
     */
    public function __construct(
        public FurniSummary $furni,
        public float $score,
        public array $reasons,
        public ?PriceHead $price,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $price = $r->nullableObject('price');

        return new self(FurniSummary::fromReader($r->object('furni')), $r->float('score'), $r->stringList('reasons'), $price === null ? null : PriceHead::fromReader($price));
    }
}
