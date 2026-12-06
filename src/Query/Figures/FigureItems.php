<?php

declare(strict_types=1);

namespace Furni\Query\Figures;

use InvalidArgumentException;

/**
 * Writes the `items` parameter of `/figures/encode` (`classname[:colorId[-colorId]],…`) from the
 * array callers pass to `encode()`, so nobody assembles commas, colons and hyphens by hand:
 *
 * ```php
 * ['clothing_harajukuhair' => [45], 'shirt_basic']      // clothing_harajukuhair:45,shirt_basic
 * ['hat_pom' => [61, 1408], 'trousers_basic' => 92]     // hat_pom:61-1408,trousers_basic:92
 * ```
 *
 * Order is preserved exactly (the server encodes items in the order given). Only what the contract
 * makes knowable is checked locally: at least one item, classnames in the format,
 * colour ids as non-negative integers, and the parameter's 1000-character limit. Whether a
 * classname exists, how many colours a part takes, and anything else is the server's decision.
 *
 * @internal
 */
final class FigureItems
{
    /** `items` maxLength in the contract. */
    public const MAX_LENGTH = 1000;

    /** A furni/clothing classname. */
    private const CLASSNAME = '/^[A-Za-z0-9_.*-]+$/';

    /**
     * @param array<mixed> $items a classname, or classname => colour id(s); anything else is rejected
     */
    public static function serialize(array $items): string
    {
        if ($items === []) {
            throw new InvalidArgumentException('encode() needs at least one item, e.g. [\'shirt_basic\'] or [\'clothing_harajukuhair\' => [45]].');
        }

        $written = [];
        $position = 0;
        foreach ($items as $key => $value) {
            [$classname, $colors] = is_string($key) ? [$key, self::colors($key, $value)] : [self::classname($position, $value), []];
            if (preg_match(self::CLASSNAME, $classname) !== 1) {
                throw new InvalidArgumentException(sprintf('"%s" is not a classname: classnames use only letters, digits and _ . * - (item #%d).', $classname, $position));
            }
            $written[] = $colors === [] ? $classname : $classname.':'.implode('-', $colors);
            $position++;
        }

        $serialized = implode(',', $written);
        if (strlen($serialized) > self::MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf('These items serialize to %d characters; the API accepts at most %d. Encode fewer items.', strlen($serialized), self::MAX_LENGTH));
        }

        return $serialized;
    }

    private static function classname(int $position, mixed $value): string
    {
        return is_string($value) ? $value : throw new InvalidArgumentException(sprintf(
            'Item #%d must be a classname, or a classname => colour id(s) pair; %s given.',
            $position,
            get_debug_type($value),
        ));
    }

    /** @return list<int> */
    private static function colors(string $classname, mixed $value): array
    {
        $ids = is_int($value) ? [$value] : (is_array($value) && array_is_list($value) ? $value : throw new InvalidArgumentException(sprintf(
            'The colours of "%s" must be a colour id or a list of colour ids, e.g. [45] or [61, 1408]; %s given.',
            $classname,
            get_debug_type($value),
        )));
        $colors = [];
        foreach ($ids as $id) {
            $colors[] = is_int($id) && $id >= 0 ? $id : throw new InvalidArgumentException(sprintf(
                'Colour ids of "%s" must be non-negative integers; %s given.',
                $classname,
                is_int($id) ? (string) $id : get_debug_type($id),
            ));
        }

        return $colors;
    }
}
