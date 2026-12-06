<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Data\Furni\ResolveCandidate;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;

/**
 * 409 ambiguous-identifier: `resolve($id)` without a `type`, and the id names both a floor and a wall
 * item (they are numbered separately). Repeat the call with `type: FurniType::Floor` or `Wall`;
 * {@see candidates()} lists both.
 */
final class AmbiguousIdentifierException extends FurniApiException
{
    /**
     * The items the id names, each as a reference plus its type. Empty when the problem document
     * did not carry them in a form this SDK version reads.
     *
     * @return list<ResolveCandidate>
     */
    public function candidates(): array
    {
        $raw = $this->problem()?->extensions['candidates'] ?? null;
        if (! is_array($raw) || ! array_is_list($raw)) {
            return [];
        }
        try {
            return Reader::of(['candidates' => $raw])->listOf('candidates', ResolveCandidate::fromReader(...));
        } catch (HydrationException) {
            return [];
        }
    }
}
