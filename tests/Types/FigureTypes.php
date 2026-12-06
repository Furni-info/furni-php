<?php

declare(strict_types=1);

namespace Furni\Tests\Types;

use Furni\Client;
use Furni\Enums\Gender;
use Furni\Hotel;

use function PHPStan\Testing\assertType;

/**
 * Static type assertions, checked by PHPStan (never executed): figure results are fully typed, so
 * IDEs autocomplete every part.
 */
function figureTypes(Client $client): void
{
    $figures = $client->hotel(Hotel::NL)->figures();
    assertType('Furni\Resources\FiguresResource', $figures);

    $encoded = $figures->encode(['clothing_harajukuhair' => [45], 'shirt_basic'], gender: Gender::Male);
    assertType('Furni\Results\Figures\EncodedFigure', $encoded);
    assertType('string', $encoded->figure);
    assertType('list<string>', $encoded->unresolved);
    assertType('list<Furni\Data\Figures\OutfitPart>', $encoded->parts);

    $decoded = $client->figures()->decode($encoded->figure);
    assertType('Furni\Enums\Gender|null', $decoded->gender);
    assertType('list<string>', $decoded->unknownParts);
    assertType('Furni\Data\Figures\OutfitPart|null', $decoded->part('hr'));

    foreach ($decoded->parts as $part) {
        assertType('list<string>|null', $part->colors);
        assertType('string|null', $part->partName);
        assertType('Furni\Meta\Ref|null', $part->furni);
        assertType('list<Furni\Meta\Ref>', $part->furniCandidates);
        assertType('Furni\Data\Figures\PartCapabilities|null', $part->capabilities);
        assertType('Furni\Data\Market\PriceHead|null', $part->price);
        assertType('string|null', $part->classname());
    }
}
