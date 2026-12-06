<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Render\Options\PoseOptions;
use InvalidArgumentException;

/** `GET /v1/render/clothing/{classname}`: one clothing item on a mannequin, or as its wardrobe icon. */
final class ClothingRender extends RenderUrl
{
    use PoseOptions;

    /** @internal */
    public function __construct(string $baseUrl, private readonly string $classname)
    {
        if ($classname === '') {
            throw new InvalidArgumentException('A clothing classname is not empty.');
        }
        parent::__construct($baseUrl);
    }

    protected function path(): string
    {
        return 'clothing/'.rawurlencode($this->classname);
    }

    /** `RRGGBB`, `RRGGBB-RRGGBB` or a {@see WearColor}; a `random` colour makes the render `no-store`. */
    public function color(string|WearColor $color): static
    {
        $value = $color instanceof WearColor ? $color->value : $color;
        if (preg_match('/^(?:[0-9A-Fa-f]{6}(?:-[0-9A-Fa-f]{6})?|promo|deterministic|random)$/', $value) !== 1) {
            throw new InvalidArgumentException('A colour is RRGGBB, RRGGBB-RRGGBB, promo, deterministic or random.');
        }

        return $this->with('color', $value)->markNoStore($value === WearColor::Random->value);
    }

    /** The mannequin body (server default `M`). */
    public function gender(Gender $gender): static
    {
        return $this->with('gender', $gender->value);
    }

    public function mannequin(Mannequin $mannequin): static
    {
        return $this->with('mannequin', $mannequin->value);
    }

    /**
     * The wardrobe-grid thumbnail: the item isolated, a 64 px square. `part` (a section name or key)
     * is required for an item spanning several sections, else `400 multipart-icon`.
     */
    public function icon(?string $part = null): static
    {
        if ($part !== null && preg_match('/^[A-Za-z]+$/', $part) !== 1) {
            throw new InvalidArgumentException('An icon part is a section name or key (the server answers invalid-part).');
        }

        return $this->with('size', 'icon')->with('part', $part);
    }
}
