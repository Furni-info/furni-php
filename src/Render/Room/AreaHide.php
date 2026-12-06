<?php

declare(strict_types=1);

namespace Furni\Render\Room;

/** A room-hider rectangle: the hidden section is not rendered. */
final readonly class AreaHide
{
    public function __construct(
        public int $rootX,
        public int $rootY,
        public int $width,
        public int $length,
        public bool $on = true,
        public bool $invert = false,
    ) {}

    /** @param array<array-key, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(
            is_int($a['rootX'] ?? null) ? $a['rootX'] : 0,
            is_int($a['rootY'] ?? null) ? $a['rootY'] : 0,
            is_int($a['width'] ?? null) ? $a['width'] : 0,
            is_int($a['length'] ?? null) ? $a['length'] : 0,
            ($a['on'] ?? true) === true,
            ($a['invert'] ?? false) === true,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['on' => $this->on, 'rootX' => $this->rootX, 'rootY' => $this->rootY, 'width' => $this->width, 'length' => $this->length, 'invert' => $this->invert];
    }
}
