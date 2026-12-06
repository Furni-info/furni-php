<?php

declare(strict_types=1);

namespace Furni\Results\Figures;

use Furni\Data\Figures\OutfitPart;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * An encoded figure (`/figures/encode`, schemas 08 FigureEncoded).
 *
 * - `figure` is the figure string. Decoding it returns exactly this string (string-exact round
 *   trip, a contract promise).
 * - `parts` are the worn parts, multi-part items expanded, plus a default body when `base` applied.
 *   Where you gave no colours the server chose them; the SDK never picks colours itself.
 * - `unresolved` lists, as you sent them, the classnames the server could not encode (unknown, or
 *   not wearable with the requested gender). They are left out of the figure, never replaced.
 *
 * When nothing at all could be encoded, the API answers `422 invalid-spec` instead
 * ({@see \Furni\Exceptions\InvalidSpecException}).
 */
final readonly class EncodedFigure extends Result
{
    /**
     * @param list<OutfitPart>        $parts      in the server's order
     * @param list<string>            $unresolved classnames that could not be encoded
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public string $figure,
        public array $parts,
        public array $unresolved,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            figure: $r->string('figure'),
            parts: $r->listOf('parts', OutfitPart::fromReader(...)),
            unresolved: $r->stringList('unresolved'),
            raw: $r->data(),
            context: $context,
        );
    }

    /** Whether every requested item was encoded. */
    public function isComplete(): bool
    {
        return $this->unresolved === [];
    }

    /** The first part of a type (`hr`, `ch`, …), or null when the figure has none. */
    public function part(string $type): ?OutfitPart
    {
        foreach ($this->parts as $part) {
            if ($part->part === $type) {
                return $part;
            }
        }

        return null;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return $this->raw;
    }
}
