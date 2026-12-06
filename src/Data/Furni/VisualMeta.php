<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\VisualBehaviour;
use Furni\Hydration\Reader;

/**
 * Render metadata for one item (`/furni/{cn}/visual`): what a previewer needs before it asks for a
 * render: directions, states with their frame counts and delays, the ids `idle` and `active`
 * resolve to, transitions and colour variants. Items whose assets were never extracted answer
 * `not_collected` (`assets-not-extracted`) and cannot be rendered.
 */
final readonly class VisualMeta
{
    /**
     * @param list<int>|null          $directions    declared directions (0–7); null: the revision's declarations are not held (unknown, never an empty list), `[]` holds and declares none
     * @param list<VisualState>       $states
     * @param array{idle: int, active: int}|array{} $semanticStates the state ids `?state=idle|active` resolve to
     * @param list<VisualTransition>  $transitions
     * @param list<int>               $colorVariants stack-marker variants (`classname*N`)
     * @param list<int>               $sizes         the pixel sizes the item has art for: a size the manifest declares but ships no art for is not one, and renders at it answer `NoArtAtSizeException`
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $classname,
        /** The revision these declarations describe. */
        public int $revision,
        public VisualBehaviour $behaviour,
        public ?array $directions,
        public bool $hasAnimation,
        public array $states,
        public array $semanticStates,
        public array $transitions,
        public array $colorVariants,
        public array $sizes,
        /** A flat catalogue icon exists. */
        public bool $icon,
        public int $tickMs,
        private array $raw,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        $semantic = $r->has('semantic_states') ? $r->object('semantic_states') : null;

        return new self(
            classname: $r->string('classname'),
            revision: $r->int('revision'),
            behaviour: $r->enum('behaviour', VisualBehaviour::class),
            directions: $r->has('directions') ? $r->intList('directions') : null,
            hasAnimation: $r->bool('has_animation'),
            states: $r->listOf('states', VisualState::fromReader(...)),
            semanticStates: $semantic === null || ! $semantic->has('idle') || ! $semantic->has('active') ? [] : ['idle' => $semantic->int('idle'), 'active' => $semantic->int('active')],
            transitions: $r->listOf('transitions', VisualTransition::fromReader(...)),
            colorVariants: $r->intList('color_variants'),
            sizes: $r->intList('sizes'),
            icon: $r->bool('icon'),
            tickMs: $r->int('tick_ms'),
            raw: $r->data(),
        );
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
