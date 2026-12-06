<?php

declare(strict_types=1);

namespace Furni\Resources;

use Furni\Context\QueryContext;
use Furni\Enums\Gender;
use Furni\Query\Figures\FigureItems;
use Furni\Query\Figures\FigurePalettesQuery;
use Furni\Query\Figures\FigureQuery;
use Furni\Query\Figures\FigureSetsQuery;
use Furni\Query\QuerySpec;
use Furni\Results\Figures\DecodedFigure;
use Furni\Results\Figures\EncodedFigure;
use InvalidArgumentException;

/**
 * `$client->figures()`: the keyless figure utilities. Getting the resource does nothing; `decode()`
 * and `encode()` are action terminals and make one request each, now (through the cache, like
 * every other terminal). Neither needs an API key, and neither sends one when the client has it.
 *
 * On a hotel context (`$client->hotel(Hotel::NL)->figures()`) the item names in the result are
 * localized to that hotel; the figure string itself does not depend on the hotel.
 *
 * ```php
 * $encoded = $client->figures()->encode(['clothing_harajukuhair' => [45], 'shirt_basic'], gender: Gender::Male);
 * $decoded = $client->figures()->decode($encoded->figure);
 * $decoded->figure === $encoded->figure;                 // true: the contract's string-exact round trip
 * ```
 */
final class FiguresResource
{
    /** @internal */
    public function __construct(private readonly QueryContext $context) {}

    /**
     * Decodes a figure string into typed parts, colours and catalogue items.
     *
     * A string the server cannot parse is `InvalidParameterException` (`param()` is `figure`). A
     * parseable figure with segments it does not know succeeds: they are listed in `unknownParts`,
     * and `figure` is the normalized form of the rest.
     */
    public function decode(string $figure): DecodedFigure
    {
        if (trim($figure) === '') {
            throw new InvalidArgumentException('decode() needs a figure string, e.g. "hr-828-45.hd-180-1".');
        }
        if ($figure === 'encode') {
            // `/figures/encode` is the encode operation's static path; it can never name a figure.
            throw new InvalidArgumentException('"encode" is not a figure string.');
        }

        return $this->query('figures.decode', ['figure' => $figure])->decoded();
    }

    /**
     * Encodes clothing classnames, with optional colour ids, into a figure string.
     *
     * ```php
     * ['clothing_harajukuhair' => [45], 'shirt_basic']   // a classname, or classname => colour id(s)
     * ['hat_pom' => [61, 1408]]                           // several colour ids for multi-colour parts
     * ```
     *
     * Items keep their order. Omitted options are not sent, so the server's documented defaults
     * apply (gender `M`, `base` on: a default body for part types the items do not cover).
     *
     * Classnames the server cannot encode are returned in `unresolved`; when none can be encoded
     * at all the API answers `InvalidSpecException` (422 invalid-spec). A malformed request that
     * only the server can detect is `InvalidParameterException` (`param()` is `items`). Input
     * errors the SDK can see (no items, a classname with forbidden characters, a negative colour
     * id, more than 1000 characters, an undocumented gender) throw `InvalidArgumentException`
     * before any request.
     *
     * @param array<int|string, string|int|list<int>> $items
     * @param Gender|string|null                      $gender `Gender::Male` or `Gender::Female` (or 'M' / 'F')
     * @param bool|null                               $base   whether to add a default body; null: the server's default
     */
    public function encode(array $items, Gender|string|null $gender = null, ?bool $base = null): EncodedFigure
    {
        return $this->query('figures.encode', [], ['items' => FigureItems::serialize($items), 'gender' => $gender, 'base' => $base])->encoded();
    }

    /**
     * Every figure set (`hr-828`, …) with its flags, palette, layers and the clothing items that
     * grant it: `filter()`, `page()`, `stream()`. Needs an API key; hotel-independent. Getting it
     * makes no request.
     */
    public function sets(): FigureSetsQuery
    {
        return new FigureSetsQuery($this->context, new QuerySpec('figures.sets'));
    }

    /**
     * Every colour palette of the figure data (palette 1 holds the skin tones): `list()`, `get($id)`.
     * Needs an API key; hotel-independent. Getting it makes no request.
     */
    public function palettes(): FigurePalettesQuery
    {
        return new FigurePalettesQuery($this->context, new QuerySpec('figures.palettes'));
    }

    /**
     * @param array<string, string> $pathParams
     * @param array<string, mixed>  $filters
     */
    private function query(string $operation, array $pathParams, array $filters = []): FigureQuery
    {
        $query = new FigureQuery($this->context, new QuerySpec($operation, $pathParams));

        return $filters === [] ? $query : $query->filteredBy($filters);
    }
}
