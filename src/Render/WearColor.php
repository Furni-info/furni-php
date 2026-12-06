<?php

declare(strict_types=1);

namespace Furni\Render;

/** The colour keywords of the `wear` grammar. A hex colour is passed as a string (`3a3a3a`, `3a3a3a-ff0000`). */
enum WearColor: string
{
    /** The item's shipped colours. */
    case Promo = 'promo';
    /** A stable per-item colour. */
    case Deterministic = 'deterministic';
    /** A fresh colour per request: the render is served `no-store`. */
    case Random = 'random';
}
