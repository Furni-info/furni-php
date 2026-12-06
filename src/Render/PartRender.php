<?php

declare(strict_types=1);

namespace Furni\Render;

use InvalidArgumentException;

/**
 * `GET /v1/render/part/{type}/{partid}`: one wardrobe part as a 64×64 icon, so untradeable
 * defaults (which have no classname) render too. Documented formats: `webp`, `png`. No options.
 */
final class PartRender extends RenderUrl
{
    /** @internal */
    public function __construct(string $baseUrl, private readonly string $type, private readonly string $partId)
    {
        if (preg_match('/^[a-z]{2}$/', $type) !== 1) {
            throw new InvalidArgumentException('A part type is two lower-case letters (hr, hd, ch, …; the server answers invalid-type).');
        }
        if (preg_match('/^[A-Za-z0-9_.*\-]+_[MF]$/', $partId) !== 1) {
            throw new InvalidArgumentException('A part id is {classname}_M|F or default_{setId}_M|F; there is no _U (the server answers invalid-partid).');
        }
        parent::__construct($baseUrl);
    }

    protected function path(): string
    {
        return 'part/'.$this->type.'/'.rawurlencode($this->partId);
    }
}
