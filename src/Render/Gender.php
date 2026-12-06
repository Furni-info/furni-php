<?php

declare(strict_types=1);

namespace Furni\Render;

/** The render gender: which body a mannequin or part is drawn on. There is no unisex value. */
enum Gender: string
{
    case Male = 'M';
    case Female = 'F';
}
