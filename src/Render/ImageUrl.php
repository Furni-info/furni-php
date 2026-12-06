<?php

declare(strict_types=1);

namespace Furni\Render;

/** A keyless image URL that {@see Render::fetch()} can fetch: a render ({@see RenderUrl}) or a badge's art ({@see BadgeArt}). */
interface ImageUrl extends \Stringable
{
    public function url(): string;

    /** The request body (a POST render only); null for a plain GET. */
    public function body(): ?string;
}
