<?php

declare(strict_types=1);

namespace Furni\Render\Room;

/** A floor furni in a {@see RoomSpec}. Only the fields you set are sent; the server applies the defaults. */
final readonly class FloorItem
{
    /** The `z` that rests the item on the highest point under its footprint (`"z": "auto"`); the server works the height out. @since 1.0.0-beta.5 */
    public const AUTO = 'auto';

    /**
     * @param string          $classname furni classname; colour variants use the stack marker (`rare_fan*6`)
     * @param int|float|string|null $z   height; {@see AUTO} rests it on whatever is under it (the server works the height out, once, when a room is composed); null: omitted, which the server reads as 0
     * @param string|null     $state     animation/toggle state as the wire sends it; null: resting
     * @param bool|null       $ghost     the 45 % alpha "placement preview" look
     * @param bool|null       $hidden    parsed but not drawn
     * @param bool|null       $animate   false freezes this item in APNG renders
     */
    public function __construct(
        public string $classname,
        public int $x,
        public int $y,
        public int|float|string|null $z = null,
        public ?int $dir = null,
        public ?string $state = null,
        public ?bool $ghost = null,
        public ?bool $hidden = null,
        public ?bool $animate = null,
    ) {
        if (is_string($z) && $z !== self::AUTO) {
            throw new \InvalidArgumentException('`z` is a number or "auto", not "'.$z.'".');
        }
    }

    /** @param array<array-key, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(
            is_string($a['classname'] ?? null) ? $a['classname'] : '',
            is_int($a['x'] ?? null) ? $a['x'] : 0,
            is_int($a['y'] ?? null) ? $a['y'] : 0,
            is_int($a['z'] ?? null) || is_float($a['z'] ?? null) || ($a['z'] ?? null) === self::AUTO ? $a['z'] : null,
            is_int($a['dir'] ?? null) ? $a['dir'] : null,
            is_scalar($a['state'] ?? null) ? (string) $a['state'] : null,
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
            'x' => $this->x,
            'y' => $this->y,
            'z' => $this->z,
            'dir' => $this->dir,
            'state' => $this->state,
            'ghost' => $this->ghost,
            'hidden' => $this->hidden,
            'animate' => $this->animate,
        ], static fn(mixed $v): bool => $v !== null);
    }
}
