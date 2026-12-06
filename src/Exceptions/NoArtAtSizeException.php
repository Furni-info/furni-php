<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * 422 no-art-at-size: a furni render at a pixel `size` the item has no art for (its manifest may
 * declare the size, but ships nothing for it). Never a scaled-down other size: ask for one of
 * {@see availableSizes()}, or `size=icon`.
 */
final class NoArtAtSizeException extends UnprocessableException
{
    /**
     * The pixel sizes the item has art for (`X-Available-Sizes`), ascending.
     *
     * @return list<int>
     */
    public function availableSizes(): array
    {
        $header = $this->response()->header('X-Available-Sizes');
        if ($header === null || trim($header) === '') {
            return [];
        }
        $sizes = array_map(static fn(string $s): int => (int) trim($s), explode(',', $header));
        sort($sizes);

        return array_values(array_unique($sizes));
    }
}
