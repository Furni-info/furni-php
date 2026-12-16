<?php

declare(strict_types=1);

namespace Furni\Meta;

use Furni\Data\Badges\BadgeImage;
use Furni\Enums\RefKind;
use Furni\Hotel;
use Furni\Hydration\Reader;

/**
 * A reference to another entity. `id` is the canonical identifier (a classname
 * for furni and clothing, a code for bundles and badges). `name` is display text at response time;
 * it is never an identifier. A badge reference also carries `image`: whether the badge's art exists
 * (null on every other kind).
 */
final readonly class Ref
{
    /**
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public RefKind $kind,
        public string $id,
        public ?Hotel $hotel,
        public ?string $name,
        /** A badge's art state and format; null on any other kind. @since 1.0.0-beta.3 */
        public ?BadgeImage $image,
        private array $raw,
    ) {}

    public static function fromReader(Reader $r): self
    {
        return new self(
            kind: $r->enum('kind', RefKind::class),
            id: $r->string('id'),
            hotel: $r->nullableEnum('hotel', Hotel::class),
            name: $r->nullableString('name'),
            image: ($image = $r->nullableObject('image')) === null ? null : BadgeImage::fromReader($image),
            raw: $r->data(),
        );
    }

    /**
     * A reference to an entity the SDK already holds, for navigation (e.g. `FurniItem::ref()`). Its
     * `raw()` holds exactly these fields.
     *
     * @internal
     */
    public static function of(RefKind $kind, string $id, ?Hotel $hotel = null, ?string $name = null): self
    {
        return new self($kind, $id, $hotel, $name, null, array_filter(['kind' => $kind->value, 'id' => $id, 'hotel' => $hotel?->value, 'name' => $name], static fn(?string $v): bool => $v !== null));
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
