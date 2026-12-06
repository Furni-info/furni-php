<?php

declare(strict_types=1);

namespace Furni\Render;

/** A facial expression (09 avatar `gesture`): a closed set. The server also accepts pretty aliases (`smile`, `happy`, `angry`, `surprised`, `speak`, `eyeblink`); pass those as a string to `gesture()`. */
enum Gesture: string
{
    case Smile = 'sml';
    case Sad = 'sad';
    case Angry = 'agr';
    case Surprised = 'srp';
    case Speak = 'spk';
    case Eyeblink = 'eyb';
}
