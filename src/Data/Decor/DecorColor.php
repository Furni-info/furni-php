<?php

declare(strict_types=1);

namespace Furni\Data\Decor;

use Furni\Hydration\Reader;

/** One colour a decor pattern comes in: the plane `id` a RoomSpec `decor` field takes, and the `hex` the pattern's grayscale texture is tinted with (null when the content states none). */
final readonly class DecorColor
{
    public function __construct(
        public string $id,
        public ?string $hex,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('id'), $r->nullableString('hex'));
    }
}
