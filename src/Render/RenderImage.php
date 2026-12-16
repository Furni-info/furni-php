<?php

declare(strict_types=1);

namespace Furni\Render;

use Furni\Enums\HandMode;
use Furni\Http\Headers;

/**
 * A fetched render: the image bytes and what the server says about them (the self-describing
 * `X-Render-*` headers of the render API), plus the validator for revalidation. Every typed accessor is
 * null when the header was not sent for this kind of render; {@see header()} reads any header.
 *
 * `$notModified` is true for a `304` answer to {@see Render::fetch()} with `ifNoneMatch`: no bytes.
 */
final readonly class RenderImage
{
    public function __construct(
        public string $bytes,
        public ?string $contentType,
        /** The validator: send it back as `ifNoneMatch`. Not byte-immutable: it moves with the renderer, catalogue and asset generations. */
        public ?string $etag,
        public ?string $cacheControl,
        public bool $notModified,
        private Headers $headers,
    ) {}

    public function header(string $name): ?string
    {
        return $this->headers->get($name);
    }

    /** Effective scale after the server's clamping. */
    public function scale(): ?int
    {
        return $this->int('X-Render-Scale');
    }

    /** `X-Render-Format`: `webp`, `png`, `apng` or `gif`. */
    public function format(): ?string
    {
        return $this->header('X-Render-Format');
    }

    /** This response *is* animated (a static subject asked as `apng` is a single frame: false). */
    public function isAnimated(): ?bool
    {
        return $this->bool('X-Render-Animated');
    }

    /** The subject has animation at all (furni). */
    public function hasAnimation(): ?bool
    {
        return $this->bool('X-Render-Has-Animation');
    }

    public function frames(): ?int
    {
        return $this->int('X-Render-Frames');
    }

    /** Direction used after snapping to a declared one. */
    public function direction(): ?int
    {
        return $this->int('X-Render-Direction');
    }

    /** `static` `ambient` `toggle` `usage` `random` `crackable` (furni). */
    public function behavior(): ?string
    {
        return $this->header('X-Render-Behavior');
    }

    /** @return list<int> the furni's declared directions */
    public function directions(): array
    {
        return $this->ints('X-Render-Directions');
    }

    /** @return list<int> the furni's selectable state ids */
    public function states(): array
    {
        return $this->ints('X-Render-States');
    }

    /** @return array<string, int> `['idle' => 0, 'active' => 1]` */
    public function semanticStates(): array
    {
        $out = [];
        foreach (explode(',', $this->header('X-Render-Semantic-States') ?? '') as $pair) {
            [$k, $v] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($k !== '' && ctype_digit($v)) {
                $out[$k] = (int) $v;
            }
        }

        return $out;
    }

    /** The numeric state a semantic token (`active`) resolved to. */
    public function stateResolved(): ?int
    {
        return $this->int('X-Render-State-Resolved');
    }

    /** The section an icon render drew (`hr`, `ch`, …). */
    public function part(): ?string
    {
        return $this->header('X-Render-Part');
    }

    /** @return list<string> sections an icon request could ask for (`X-Available-Parts`: sent on success and on error) */
    public function availableParts(): array
    {
        return self::tokens($this->header('X-Available-Parts'));
    }

    /** The hotel a user render resolved the name on. */
    public function hotel(): ?string
    {
        return $this->header('X-Data-Hotel');
    }

    /** `X-Render-Mode` (hand items): the mode drawn, `crr` (carry) or `drk` (drink). @since 1.0.0-beta.4 */
    public function mode(): ?HandMode
    {
        $mode = $this->header('X-Render-Mode');

        return $mode === null ? null : HandMode::fromWire(strtolower(trim($mode)));
    }

    /**
     * `X-Available-Directions` (hand items; sent on success and on error): the directions the item has art
     * for in the mode drawn or asked for, ascending.
     *
     * @since 1.0.0-beta.4
     *
     * @return list<int>
     */
    public function availableDirections(): array
    {
        $directions = $this->ints('X-Available-Directions');
        sort($directions);

        return $directions;
    }

    /**
     * `X-Available-Modes` (hand items; sent on success and on error): the modes the item has art in at any direction.
     *
     * @since 1.0.0-beta.4
     *
     * @return list<HandMode>
     */
    public function availableModes(): array
    {
        return array_map(static fn(string $m): HandMode => HandMode::fromWire(strtolower($m)), self::tokens($this->header('X-Available-Modes')));
    }

    /**
     * `X-Render-Canvas-Origin` on a furni render of 64-px art: `[x, y]`, where in the delivered image (output
     * pixels, so already scaled) the room point lies that the item stands on as a floor item. It is the same
     * reference as a room render's {@see tileOrigin()}: to lay the image over a room render, put its top-left at
     * `room.pixelOf(x, y, z) - canvasOrigin` (a wall item's wall point lies one scaled pixel further right). Either
     * number may be negative, when the point lies outside the art. Null when the header was not sent: `size=32`
     * or `icon`, a `304` answer (a `200` served from a cache does carry it), or a render that does not place its image.
     *
     * @since 1.0.0-beta.4
     *
     * @return array{int, int}|null
     */
    public function canvasOrigin(): ?array
    {
        $v = $this->header('X-Render-Canvas-Origin');
        if ($v === null || preg_match('/^\s*x=(-?\d+),\s*y=(-?\d+)\s*$/', $v, $m) !== 1) {
            return null;
        }

        return [(int) $m[1], (int) $m[2]];
    }

    /** @return array{int, int}|null room plan size in tiles: [width, length] */
    public function roomSize(): ?array
    {
        return $this->pair('X-Render-Room-Size', 'x');
    }

    /** @return array{int, int}|null `[x, y]` pixel of room point (0,0,0) in the delivered image: crop- and scale-adjusted; re-read on every render. */
    public function tileOrigin(): ?array
    {
        return $this->pair('X-Render-Tile-Origin', ',');
    }

    /**
     * The pixel of a room point: `origin + ((x−y)·32, (x+y)·16 − z·32)·scale`.
     *
     * @return array{int, int}|null null when the response carries no tile origin (not a room render)
     */
    public function pixelOf(int $x, int $y, int|float $z = 0): ?array
    {
        $origin = $this->tileOrigin();
        if ($origin === null) {
            return null;
        }
        $scale = $this->scale() ?? 1;

        return [(int) round($origin[0] + ($x - $y) * 32 * $scale), (int) round($origin[1] + (($x + $y) * 16 - $z * 32) * $scale)];
    }

    /** @return list<string> items the renderer skipped (unknown classnames…); the render succeeded anyway */
    public function warnings(): array
    {
        return self::tokens($this->header('X-Render-Warnings'));
    }

    /** apng rooms: the scene's natural period in ticks. */
    public function periodTicks(): ?int
    {
        return $this->int('X-Render-Period-Ticks');
    }

    public function loopTicks(): ?int
    {
        return $this->int('X-Render-Loop-Ticks');
    }

    /** apng rooms: the output budget cut the loop short. */
    public function isTruncated(): ?bool
    {
        return $this->bool('X-Render-Truncated');
    }

    /** `dither` or `threshold` on gif. */
    public function gifAlpha(): ?string
    {
        return $this->header('X-Render-Gif-Alpha');
    }

    /** A human hint, such as to use apng for true alpha. */
    public function notice(): ?string
    {
        return $this->header('X-Render-Notice');
    }

    private function int(string $name): ?int
    {
        $v = $this->header($name);

        return $v !== null && preg_match('/^-?\d+$/', $v) === 1 ? (int) $v : null;
    }

    private function bool(string $name): ?bool
    {
        return match (strtolower($this->header($name) ?? '')) {
            'true' => true,
            'false' => false,
            default => null,
        };
    }

    /** @return list<int> */
    private function ints(string $name): array
    {
        return array_map('intval', array_values(array_filter(self::tokens($this->header($name)), 'ctype_digit')));
    }

    /** @return list<string> */
    private static function tokens(?string $value): array
    {
        return $value === null ? [] : array_values(array_filter(array_map('trim', explode(',', $value)), static fn(string $t): bool => $t !== ''));
    }

    /** @return array{int, int}|null */
    private function pair(string $name, string $separator): ?array
    {
        $v = $this->header($name);
        if ($v === null || preg_match('/^(-?\d+)'.preg_quote($separator, '/').'(-?\d+)$/', $v, $m) !== 1) {
            return null;
        }

        return [(int) $m[1], (int) $m[2]];
    }
}
