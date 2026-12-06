<?php

declare(strict_types=1);

namespace FurniClub;

use DateTimeInterface;
use Furni\Hotel;

/** Escaping and formatting helpers for templates (`$h`). */
final class Html
{
    public function __construct(
        public readonly Links $link,
        public readonly Imagery $images,
        public readonly Hotel $hotel,
    ) {}

    public function e(string|int|float|null $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * A picture with a placeholder. Without an image source, or when the image fails to load, the
     * frame shows a pixel placeholder instead of a broken image.
     *
     * @param string $alt empty for decorative pictures next to their own name
     */
    public function art(?string $src, string $alt, string $size = 'card', string $glyph = ''): string
    {
        $glyph = $this->e(mb_strtoupper(mb_substr($glyph !== '' ? $glyph : $alt, 0, 1)));
        if ($src === null) {
            return '<span class="art art--'.$this->e($size).' art--empty" data-glyph="'.$glyph.'" aria-hidden="true"></span>';
        }

        return '<span class="art art--'.$this->e($size).'" data-glyph="'.$glyph.'">'
            .'<img src="'.$this->e($src).'" alt="'.$this->e($alt).'" loading="lazy" decoding="async" data-fallback></span>';
    }

    /** A date as visitors read it; Furni.info's times are UTC. */
    public function date(?DateTimeInterface $at, string $unknown = 'unknown'): string
    {
        return $at === null ? $unknown : $this->e($at->format('j M Y'));
    }

    public function number(int $n): string
    {
        return number_format($n, 0, '.', ',');
    }

    public function plural(int $n, string $one, string $many): string
    {
        return $this->number($n).' '.($n === 1 ? $one : $many);
    }

    /** A catalogue category or line code as a label: `wall_decoration` → "Wall decoration". */
    public function label(?string $code): string
    {
        return $code === null || $code === '' ? '—' : $this->e(ucfirst(str_replace('_', ' ', $code)));
    }

    public function hotelName(?Hotel $hotel = null): string
    {
        return $this->e(Hotels::label($hotel ?? $this->hotel));
    }
}
