<?php

declare(strict_types=1);

namespace Furni\Render\Room;

/**
 * The document every room render mode consumes (RoomSpec). Immutable: each `with…`
 * returns a copy. Only what you set is sent, so the server's defaults and canonicalisation decide
 * the stored identity (the SDK never computes a composed room's id).
 *
 * ```php
 * $spec = RoomSpec::plan(['xxxxx', 'x000x', 'x000x', 'xxxxx'])
 *     ->withDoor(1, 2)
 *     ->withDecor(floor: '111', wallpaper: '201')
 *     ->withItem(new FloorItem('throne', 2, 2, dir: 2));
 * ```
 *
 * Furni stacked on one tile: {@see RoomStack} (`withStack()`), or `new FloorItem(…, z: FloorItem::AUTO)`; the server works out the heights.
 *
 * `avatars[]` is not modelled: V1 rejects it (`422 invalid-spec`).
 */
final readonly class RoomSpec
{
    public const VERSION = 1;

    /**
     * @param list<FloorItem>           $items
     * @param list<RoomStack>           $stacks
     * @param list<WallItem>            $wallItems
     * @param list<AreaHide>            $areaHides
     * @param array<string, mixed>|null $door
     * @param array<string, mixed>|null $walls
     * @param array<string, mixed>|null $decor
     * @param array<string, mixed>      $extra     top-level fields this SDK version does not model, kept so a `fromArray()` round-trip loses nothing
     */
    private function __construct(
        public string $plan,
        public ?array $door = null,
        public int|float|null|false $wallHeight = false,
        public ?bool $scale32 = null,
        public ?array $walls = null,
        public int|float|null $floorThickness = null,
        public ?array $decor = null,
        public array $items = [],
        public array $stacks = [],
        public array $wallItems = [],
        public array $areaHides = [],
        public array $extra = [],
    ) {}

    /** @param string|list<string> $rows heightmap rows (joined by `\r`), or the finished plan string */
    public static function plan(string|array $rows): self
    {
        return new self(is_array($rows) ? implode("\r", $rows) : $rows);
    }

    public function withDoor(int $x, int $y): self
    {
        return $this->copy(door: ['x' => $x, 'y' => $y]);
    }

    /** Fixed wall height in z units; `null` sends an explicit `null` (automatic). */
    public function withWallHeight(int|float|null $height): self
    {
        return $this->copy(wallHeight: $height);
    }

    public function withScale32(bool $scale32 = true): self
    {
        return $this->copy(scale32: $scale32);
    }

    public function withWalls(?bool $hidden = null, int|float|null $thickness = null): self
    {
        return $this->copy(walls: array_filter(['hidden' => $hidden, 'thickness' => $thickness], static fn(mixed $v): bool => $v !== null));
    }

    public function withFloorThickness(int|float $thickness): self
    {
        return $this->copy(floorThickness: $thickness);
    }

    /**
     * Official ids as the wire sends them; `"0"`, `"0.0"` and empty are the defaults.
     *
     * A landscape id is `{sky}.{scene}`, taken from the decor catalogue (`$client->roomDecor()`);
     * scenes start at 1 and `0.0` is the default. The landscape shows only through window items placed
     * on a wall, so a room without one never shows it. A well-formed id the catalogue does not hold
     * is refused with 422 `unknown-landscape` (`UnknownLandscapeException`).
     */
    public function withDecor(?string $floor = null, ?string $wallpaper = null, ?string $landscape = null): self
    {
        return $this->copy(decor: array_filter(['floor' => $floor, 'wallpaper' => $wallpaper, 'landscape' => $landscape], static fn(mixed $v): bool => $v !== null));
    }

    public function withItem(FloorItem ...$items): self
    {
        return $this->copy(items: [...$this->items, ...array_values($items)]);
    }

    /**
     * Stacks the server places: each item rests on the highest point under its footprint, so you never
     * work out a height. Heights are frozen when a composed room is created. See {@see RoomStack}.
     *
     * @since 1.0.0-beta.5
     */
    public function withStack(RoomStack ...$stacks): self
    {
        return $this->copy(stacks: [...$this->stacks, ...array_values($stacks)]);
    }

    public function withWallItem(WallItem ...$items): self
    {
        return $this->copy(wallItems: [...$this->wallItems, ...array_values($items)]);
    }

    public function withAreaHide(AreaHide ...$hides): self
    {
        return $this->copy(areaHides: [...$this->areaHides, ...array_values($hides)]);
    }

    /**
     * From a decoded document, such as a composed room's `spec`. Fields this version does not model are kept in `extra`.
     *
     * @param array<array-key, mixed> $a
     */
    public static function fromArray(array $a): self
    {
        $known = ['version', 'plan', 'door', 'wallHeight', 'scale32', 'walls', 'floorThickness', 'decor', 'items', 'stacks', 'wallItems', 'areaHides'];
        $items = [];
        foreach (is_array($a['items'] ?? null) ? $a['items'] : [] as $i) {
            if (is_array($i)) {
                $items[] = FloorItem::fromArray($i);
            }
        }
        $stacks = [];
        foreach (is_array($a['stacks'] ?? null) ? $a['stacks'] : [] as $i) {
            if (is_array($i)) {
                $stacks[] = RoomStack::fromArray($i);
            }
        }
        $wallItems = [];
        foreach (is_array($a['wallItems'] ?? null) ? $a['wallItems'] : [] as $i) {
            if (is_array($i)) {
                $wallItems[] = WallItem::fromArray($i);
            }
        }
        $hides = [];
        foreach (is_array($a['areaHides'] ?? null) ? $a['areaHides'] : [] as $i) {
            if (is_array($i)) {
                $hides[] = AreaHide::fromArray($i);
            }
        }
        $extra = [];
        foreach (array_diff_key($a, array_flip($known)) as $k => $v) {
            $extra[(string) $k] = $v;
        }
        $plan = $a['plan'] ?? '';

        return new self(
            is_string($plan) ? $plan : '',
            self::stringKeyed($a['door'] ?? null),
            array_key_exists('wallHeight', $a) ? (is_int($a['wallHeight']) || is_float($a['wallHeight']) ? $a['wallHeight'] : null) : false,
            is_bool($a['scale32'] ?? null) ? $a['scale32'] : null,
            self::stringKeyed($a['walls'] ?? null),
            is_int($a['floorThickness'] ?? null) || is_float($a['floorThickness'] ?? null) ? $a['floorThickness'] : null,
            self::stringKeyed($a['decor'] ?? null),
            $items,
            $stacks,
            $wallItems,
            $hides,
            $extra,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = ['version' => self::VERSION, 'plan' => $this->plan];
        if ($this->door !== null) {
            $out['door'] = $this->door;
        }
        if ($this->wallHeight !== false) {
            $out['wallHeight'] = $this->wallHeight;
        }
        foreach (['scale32' => $this->scale32, 'walls' => $this->walls, 'floorThickness' => $this->floorThickness, 'decor' => $this->decor] as $k => $v) {
            if ($v !== null) {
                $out[$k] = $v;
            }
        }
        if ($this->items !== []) {
            $out['items'] = array_map(static fn(FloorItem $i): array => $i->toArray(), $this->items);
        }
        if ($this->stacks !== []) {
            $out['stacks'] = array_map(static fn(RoomStack $s): array => $s->toArray(), $this->stacks);
        }
        if ($this->wallItems !== []) {
            $out['wallItems'] = array_map(static fn(WallItem $i): array => $i->toArray(), $this->wallItems);
        }
        if ($this->areaHides !== []) {
            $out['areaHides'] = array_map(static fn(AreaHide $i): array => $i->toArray(), $this->areaHides);
        }

        return $out + $this->extra;
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @return array<string, mixed>|null */
    private static function stringKeyed(mixed $v): ?array
    {
        if (! is_array($v)) {
            return null;
        }
        $out = [];
        foreach ($v as $k => $x) {
            $out[(string) $k] = $x;
        }

        return $out;
    }

    /**
     * @param array<string, mixed>|null $door
     * @param array<string, mixed>|null $walls
     * @param array<string, mixed>|null $decor
     * @param list<FloorItem>|null      $items
     * @param list<RoomStack>|null      $stacks
     * @param list<WallItem>|null       $wallItems
     * @param list<AreaHide>|null       $areaHides
     */
    private function copy(
        ?array $door = null,
        int|float|null|false $wallHeight = false,
        ?bool $scale32 = null,
        ?array $walls = null,
        int|float|null $floorThickness = null,
        ?array $decor = null,
        ?array $items = null,
        ?array $stacks = null,
        ?array $wallItems = null,
        ?array $areaHides = null,
    ): self {
        return new self(
            $this->plan,
            $door ?? $this->door,
            $wallHeight === false ? $this->wallHeight : $wallHeight,
            $scale32 ?? $this->scale32,
            $walls ?? $this->walls,
            $floorThickness ?? $this->floorThickness,
            $decor ?? $this->decor,
            $items ?? $this->items,
            $stacks ?? $this->stacks,
            $wallItems ?? $this->wallItems,
            $areaHides ?? $this->areaHides,
            $this->extra,
        );
    }
}
