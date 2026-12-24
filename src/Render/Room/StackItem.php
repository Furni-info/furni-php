<?php

declare(strict_types=1);

namespace Furni\Render\Room;

/**
 * One item of a {@see RoomStack} when a bare classname is not enough. Only the fields you set are sent. It
 * has no `x`, `y` or `z`: the server places it on the stack's tile and works out its height.
 *
 * @since 1.0.0-beta.5
 */
final readonly class StackItem
{
    /**
     * @param string      $classname furni classname
     * @param string|null $state     animation/toggle state as the wire sends it; null: resting
     * @param int|null    $dir       this item's direction; null: the stack's `dir`
     * @param bool|null   $ghost     the 45 % alpha "placement preview" look
     * @param bool|null   $hidden    parsed but not drawn
     * @param bool|null   $animate   false freezes this item in APNG renders
     */
    public function __construct(
        public string $classname,
        public ?string $state = null,
        public ?int $dir = null,
        public ?bool $ghost = null,
        public ?bool $hidden = null,
        public ?bool $animate = null,
    ) {}

    /** @param array<array-key, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(
            is_string($a['classname'] ?? null) ? $a['classname'] : '',
            is_scalar($a['state'] ?? null) ? (string) $a['state'] : null,
            is_int($a['dir'] ?? null) ? $a['dir'] : null,
            is_bool($a['ghost'] ?? null) ? $a['ghost'] : null,
            is_bool($a['hidden'] ?? null) ? $a['hidden'] : null,
            is_bool($a['animate'] ?? null) ? $a['animate'] : null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'classname' => $this->classname,
            'state' => $this->state,
            'dir' => $this->dir,
            'ghost' => $this->ghost,
            'hidden' => $this->hidden,
            'animate' => $this->animate,
        ], static fn(mixed $v): bool => $v !== null);
    }
}
