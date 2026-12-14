<?php

declare(strict_types=1);

namespace Furni\Data\Badges;

use Furni\Data\Users\BadgeAchievement;
use Furni\Enums\BadgeMatchedOn;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * One badge search hit (`/badges/search`), in the server's ranking: a ranked sample, not an enumeration.
 *
 * `name` and `description` are in the requested hotel's language where the badge exists there, and
 * otherwise com's English text (null when the badge is not on com). `matchedName` is the text that
 * matched, verbatim: it may be another hotel's wording than `name`, in which case `matchedHotel` says
 * whose. `image` is null while no art mirror is held.
 *
 * @since 1.0.0-beta.2
 */
final readonly class BadgeSearchHit
{
    /**
     * @param list<Hotel>             $hotels the hotels the badge exists on
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $code,
        public ?string $name,
        public ?string $description,
        public ?BadgeAchievement $achievement,
        public ?BadgeImage $image,
        public array $hotels,
        /** Similarity of the kept candidate, 0–1. The ranking is the server's: do not re-sort by this. */
        public float $score,
        public BadgeMatchedOn $matchedOn,
        /** The name text or the code that matched. */
        public string $matchedName,
        /** The hotel whose name matched; null when the code matched. */
        public ?Hotel $matchedHotel,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $achievement = $r->nullableObject('achievement');
        $image = $r->nullableObject('image');

        return new self(
            code: $r->string('code'),
            name: $r->nullableString('name'),
            description: $r->nullableString('description'),
            achievement: $achievement === null ? null : BadgeAchievement::fromReader($achievement),
            image: $image === null ? null : BadgeImage::fromReader($image),
            hotels: array_map(static fn(string $h): Hotel => Hotel::fromWire($h), $r->stringList('hotels')),
            score: $r->float('score'),
            matchedOn: $r->enum('matched_on', BadgeMatchedOn::class),
            matchedName: $r->string('matched_name'),
            matchedHotel: $r->nullableEnum('matched_hotel', Hotel::class),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
