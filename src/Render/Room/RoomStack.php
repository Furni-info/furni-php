<?php

declare(strict_types=1);

namespace Furni\Render\Room;

/**
 * A stack the server places on one tile of a {@see RoomSpec}: furni listed bottom first, each resting on the
 * highest point under its footprint (the plan's tile height and whatever lies there before it).
 *
 * The SDK does no height maths. The server works out every `z` from the furni's own default stack height and
 * the room it sits in, so a stack in a fansite never needs a number from you. For a composed room the heights
 * are worked out once, when it is created, and frozen for that id (`get()->spec` returns the items with their
 * `z`, not the stacks).
 *
 * ```php
 * $spec = RoomSpec::plan(['xxxxx', 'x000x', 'x000x', 'x000x', 'xxxxx'])
 *     ->withStack(RoomStack::at(2, 2, dir: 2)->with('wf_trg_at_given_time', 'wf_act_move_furni_as_group', 'wf_act_show_message'));
 * ```
 *
 * @since 1.0.0-beta.5
 */
final readonly class RoomStack
{
    /**
     * @param int|null                 $dir   the default direction of its items (the server's default is 0); an item's own `dir` overrides it
     * @param list<string|StackItem>   $items bottom first; a bare string is a classname
     */
    public function __construct(
        public int $x,
        public int $y,
        public ?int $dir = null,
        public array $items = [],
    ) {}

    /** An empty stack on a tile; add its furni, bottom first, with {@see with()}. */
    public static function at(int $x, int $y, ?int $dir = null): self
    {
        return new self($x, $y, $dir);
    }

    /** The stack with these items put on top of it (a classname, or a {@see StackItem} for a state, direction or flag). */
    public function with(string|StackItem ...$items): self
    {
        return new self($this->x, $this->y, $this->dir, [...$this->items, ...array_values($items)]);
    }

    /** @param array<array-key, mixed> $a */
    public static function fromArray(array $a): self
    {
        $items = [];
        foreach (is_array($a['items'] ?? null) ? $a['items'] : [] as $i) {
            if (is_string($i)) {
                $items[] = $i;
            } elseif (is_array($i)) {
                $items[] = StackItem::fromArray($i);
            }
        }

        return new self(
            is_int($a['x'] ?? null) ? $a['x'] : 0,
            is_int($a['y'] ?? null) ? $a['y'] : 0,
            is_int($a['dir'] ?? null) ? $a['dir'] : null,
            $items,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = ['x' => $this->x, 'y' => $this->y];
        if ($this->dir !== null) {
            $out['dir'] = $this->dir;
        }
        $out['items'] = array_map(static fn(string|StackItem $i): string|array => is_string($i) ? $i : $i->toArray(), $this->items);

        return $out;
    }
}
