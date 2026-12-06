<?php

declare(strict_types=1);

namespace Furni\Render;

use InvalidArgumentException;
use Stringable;

/**
 * One piece of the `wear` grammar: `classname[@part][:color]`. A bare classname wears the whole
 * item; `@part` targets one section by name (`chest`, `hair`, …) or key (`ch`, `hr`, …).
 */
final readonly class WearPiece implements Stringable
{
    public ?string $color;

    /** @param string|WearColor|null $color `RRGGBB`, `RRGGBB-RRGGBB` or a {@see WearColor} */
    public function __construct(public string $classname, public ?string $part = null, string|WearColor|null $color = null)
    {
        if ($classname === '' || preg_match('/[,@:\s]/', $classname) === 1) {
            throw new InvalidArgumentException('A wear classname is non-empty and has no comma, @, colon or whitespace.');
        }
        if ($part !== null && preg_match('/^[A-Za-z]+$/', $part) !== 1) {
            throw new InvalidArgumentException('A wear part is a section name or key (letters only).');
        }
        $color = $color instanceof WearColor ? $color->value : $color;
        if ($color !== null && preg_match('/^(?:[0-9A-Fa-f]{6}(?:-[0-9A-Fa-f]{6})?|promo|deterministic|random)$/', $color) !== 1) {
            throw new InvalidArgumentException('A wear colour is RRGGBB, RRGGBB-RRGGBB, promo, deterministic or random.');
        }
        $this->color = $color;
    }

    /** A `random` colour makes the render `no-store` and different on every request. */
    public function isRandom(): bool
    {
        return $this->color === WearColor::Random->value;
    }

    public function __toString(): string
    {
        return $this->classname.($this->part === null ? '' : '@'.$this->part).($this->color === null ? '' : ':'.$this->color);
    }
}
