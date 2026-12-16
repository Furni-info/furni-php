<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * One furni search hit as a hotel-wide search carries it (the `/furni/search` item): the item's
 * `summary`, its `score` (0–1 trigram similarity of the best-matching localization) and
 * `matchedName` (the localization, or classname, that matched). `$client->furni()->search()` returns
 * `matchedHotel` (the hotel whose name text matched; null when the classname matched). `$client->furni()->search()` returns
 * the same hits as `FurniMatch`, which can carry relations; this one is plain data.
 *
 * @since 1.0.0-beta.2
 */
final readonly class FurniSearchHit
{
    public function __construct(
        public FurniSummary $summary,
        public float $score,
        public string $matchedName,
        /** Wire `matched_hotel`: the hotel whose name text matched; null when the classname matched. @since 1.0.0-beta.3 */
        public ?Hotel $matchedHotel = null,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(FurniSummary::fromReader($r), $r->float('score'), $r->string('matched_name'), $r->nullableEnum('matched_hotel', Hotel::class));
    }
}
