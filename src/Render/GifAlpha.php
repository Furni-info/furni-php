<?php

declare(strict_types=1);

namespace Furni\Render;

/** `?gifalpha=` (gif only; accepted and ignored on other formats): how translucency becomes 1-bit alpha. */
enum GifAlpha: string
{
    /** Ordered-pattern stippling, so glows survive as texture. The server default. */
    case Dither = 'dither';
    /** A cut at about 50 % opacity: crisper edges, soft glows lost. */
    case Threshold = 'threshold';
}
