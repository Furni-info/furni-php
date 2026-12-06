<?php

declare(strict_types=1);

namespace Furni\Render\Room;

/** A wall item in a {@see RoomSpec}. */
final readonly class WallItem
{
    /**
     * @param string                          $placement the game's wire placement string, verbatim (`:w=4,18 l=28,254 l`)
     * @param string|null                     $state     state as the wire sends it; null: resting
     * @param array<array-key, mixed>|null    $stuffData moodlights (`dimmer_*`) read their config from here
     */
    public function __construct(
        public string $classname,
        public string $placement,
        public ?string $state = null,
        public ?array $stuffData = null,
    ) {}

    /** @param array<array-key, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(
            is_string($a['classname'] ?? null) ? $a['classname'] : '',
            is_string($a['placement'] ?? null) ? $a['placement'] : '',
            is_scalar($a['state'] ?? null) ? (string) $a['state'] : null,
            is_array($a['stuffData'] ?? null) ? $a['stuffData'] : null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'classname' => $this->classname,
            'placement' => $this->placement,
            'state' => $this->state,
            'stuffData' => $this->stuffData,
        ], static fn(mixed $v): bool => $v !== null);
    }
}
