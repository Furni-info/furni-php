<?php

declare(strict_types=1);

namespace Furni\Render;

/** The image format a render URL asks for (the `.ext`). `webp` is the default and always a still (animation is `apng` or `gif`: an animated state asked as `.webp` without `frame` returns the resting still with `X-Render-Animated: false`;); `gif` is the 1-bit-alpha compatibility format. */
enum RenderFormat: string
{
    case Webp = 'webp';
    case Png = 'png';
    case Apng = 'apng';
    case Gif = 'gif';

    public function mime(): string
    {
        return 'image/'.$this->value;
    }
}
