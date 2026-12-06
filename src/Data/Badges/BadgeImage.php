<?php

declare(strict_types=1);

namespace Furni\Data\Badges;

use Furni\Enums\BadgeImageFormat;
use Furni\Enums\BadgeImageState;
use Furni\Hydration\Reader;

/** Whether a badge's art exists, and its format (null when missing). */
final readonly class BadgeImage
{
    public function __construct(
        public BadgeImageState $state,
        public ?BadgeImageFormat $format,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->enum('state', BadgeImageState::class), $r->nullableEnum('format', BadgeImageFormat::class));
    }
}
