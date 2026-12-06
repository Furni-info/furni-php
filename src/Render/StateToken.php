<?php

declare(strict_types=1);

namespace Furni\Render;

/**
 * A furni's semantic state tokens (09): `idle` (aliases `off`, `default`) and `active` (aliases
 * `on`, `toggled`). An item's numeric state ids are its own (`/furni/{cn}/visual`, or the
 * `X-Render-States` header of a render); an unknown token is `400 invalid-state`.
 */
enum StateToken: string
{
    case Idle = 'idle';
    case Off = 'off';
    case Default = 'default';
    case Active = 'active';
    case On = 'on';
    case Toggled = 'toggled';
}
