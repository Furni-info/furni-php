<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Render\Options\PoseOptions;
use InvalidArgumentException;

/** `GET /v1/render/outfit?wear=`: an outfit composed from item classnames and colours on a mannequin. */
final class OutfitRender extends RenderUrl
{
    use PoseOptions;

    /** @internal */
    public function __construct(string $baseUrl, WearPiece ...$pieces)
    {
        if ($pieces === []) {
            throw new InvalidArgumentException('An outfit render needs at least one piece (the server answers no-wear).');
        }
        parent::__construct($baseUrl, ['wear' => implode(',', array_map('strval', $pieces))]);
        $this->randomColour = array_filter($pieces, static fn(WearPiece $p): bool => $p->isRandom()) !== [];
    }

    private bool $randomColour;

    protected function path(): string
    {
        return 'outfit';
    }

    public function isNoStore(): bool
    {
        return $this->randomColour || parent::isNoStore();
    }

    public function gender(Gender $gender): static
    {
        return $this->with('gender', $gender->value);
    }

    public function mannequin(Mannequin $mannequin): static
    {
        return $this->with('mannequin', $mannequin->value);
    }
}
