<?php

declare(strict_types=1);

namespace Furni\Data\Badges;

use Furni\Data\Users\BadgeAchievement;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A badge (`/badges`): its identity and art, the hotels it exists on, and on a hotel context its
 * `facet` there. `image` is null while no art mirror is held (group `image`, `badge-art-not-mirrored`).
 */
final readonly class BadgeSummary
{
    /**
     * @param list<Hotel>             $hotels
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $code,
        public ?string $name,
        public ?string $description,
        public ?BadgeAchievement $achievement,
        public ?BadgeImage $image,
        public array $hotels,
        /** Only from `$client->hotel(…)->badges()`; null on a hotel where the badge does not exist. */
        public ?BadgeHotelFacet $facet,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $achievement = $r->nullableObject('achievement');
        $image = $r->nullableObject('image');
        $facet = $r->nullableObject('facet');

        return new self(
            code: $r->string('code'),
            name: $r->nullableString('name'),
            description: $r->nullableString('description'),
            achievement: $achievement === null ? null : BadgeAchievement::fromReader($achievement),
            image: $image === null ? null : BadgeImage::fromReader($image),
            hotels: array_map(static fn(string $h): Hotel => Hotel::fromWire($h), $r->stringList('hotels')),
            facet: $facet === null ? null : BadgeHotelFacet::fromReader($facet),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
