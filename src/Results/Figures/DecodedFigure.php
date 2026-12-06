<?php

declare(strict_types=1);

namespace Furni\Results\Figures;

use Furni\Data\Figures\OutfitPart;
use Furni\Enums\Gender;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * A decoded figure (`/figures/{figure}`, schemas 08 FigureDecoded).
 *
 * `figure` is the server's **normalized** form of the input: the parts it could resolve,
 * re-serialized. It need not equal the string you sent; segments it could not resolve are listed,
 * unchanged, in `unknownParts` instead. For a figure produced by `encode()` the contract promises
 * `decode($encoded->figure)->figure === $encoded->figure`.
 */
final readonly class DecodedFigure extends Result
{
    /**
     * @param list<OutfitPart>        $parts        in the server's order
     * @param list<string>            $unknownParts segments that could not be resolved, as sent
     * @param array<array-key, mixed> $raw
     */
    private function __construct(
        public string $figure,
        /** Inferred from the parts; null when they do not settle it. */
        public ?Gender $gender,
        public array $parts,
        public array $unknownParts,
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
            gender: $r->nullableEnum('gender', Gender::class),
            parts: $r->listOf('parts', OutfitPart::fromReader(...)),
            unknownParts: $r->stringList('unknown_parts'),
            raw: $r->data(),
            context: $context,
        );
    }

    /** Whether every segment of the input was resolved. */
    public function isFullyResolved(): bool
    {
        return $this->unknownParts === [];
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
