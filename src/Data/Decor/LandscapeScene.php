<?php

declare(strict_types=1);

namespace Furni\Data\Decor;

use Furni\Hydration\Reader;

/**
 * A landscape scene: `id` is the `{scene}` half of a `{sky}.{scene}` landscape id. `layers` are its
 * foreground textures, back to front; `defaultSky` is the sky the content pairs it with. `label` is generated (`Scene {id}`).
 */
final readonly class LandscapeScene
{
    /**
     * @param list<string> $layers texture names, back to front
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $layers,
        public int $texWidth,
        public int $texHeight,
        public bool $hasItems,
        public string $defaultSky,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            $r->string('id'),
            $r->string('label'),
            $r->stringList('layers'),
            $r->int('tex_w'),
            $r->int('tex_h'),
            $r->bool('has_items'),
            $r->string('default_sky'),
        );
    }
}
