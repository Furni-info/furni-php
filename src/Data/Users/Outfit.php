<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use Furni\Data\Figures\OutfitPart;
use Furni\Enums\Gender;
use Furni\Hydration\Reader;
use Furni\Meta\Timing;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * A user's current figure decoded into catalogue items, with its market value on the hotel
 * (`/users/{id}/outfit`). Each part's `price` is a full price head: switch on its `state`.
 *
 * The figure is the last confirmed one: a change shows on its second sighting, so a very recent
 * change may not. `timing->earliest` is the last sighting of the previous figure.
 */
final readonly class Outfit extends Result
{
    /**
     * @param list<OutfitPart> $parts
     */
    public function __construct(
        public string $habboId,
        public string $figure,
        public ?Gender $gender,
        public array $parts,
        public ?OutfitValuation $valuation,
        public Timing $timing,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        $valuation = $r->nullableObject('valuation');

        return new self(
            habboId: $r->string('habbo_id'),
            figure: $r->string('figure'),
            gender: $r->nullableEnum('gender', Gender::class),
            parts: $r->listOf('parts', OutfitPart::fromReader(...)),
            valuation: $valuation === null ? null : OutfitValuation::fromReader($valuation),
            timing: Timing::fromReader($r->object('timing')),
            context: $context,
        );
    }
}
