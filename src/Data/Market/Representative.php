<?php

declare(strict_types=1);

namespace Furni\Data\Market;

use DateTimeImmutable;
use Furni\Hydration\Reader;

/**
 * The cheapest listing Habbo shows for a group at the latest sweep (OBJECTS `MarketEntry`
 * `representative`). `since` is when this `offerId` most recently became the representative.
 */
final readonly class Representative
{
    public function __construct(
        public string $offerId,
        public int $price,
        public DateTimeImmutable $since,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('offer_id'), $r->int('price'), $r->timestamp('since'));
    }
}
