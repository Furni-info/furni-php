<?php

declare(strict_types=1);

/**
 * An outfit tool in plain PHP: turn clothing classnames into a Habbo figure string, show what each
 * part is, and read a figure back. Both calls are keyless, so no API key is needed.
 *
 *     php examples/outfit-tool.php
 *
 * Things worth knowing:
 *
 * - Colours are palette colour ids, per item: `'clothing_harajukuhair' => [45]`. Parts with more
 *   than one colour take a list (`[61, 1408]`). Give no colours and the server picks them; the
 *   SDK never guesses colours for you.
 * - Items the server cannot wear (unknown, or not for this gender) come back in `$encoded->unresolved`.
 *   They are simply not in the figure; nothing is swapped in for them. If *none* can be worn you
 *   get an InvalidSpecException instead.
 * - `decode()` returns the server's normalized figure: the parts it knows, re-serialized. For an
 *   arbitrary string that may differ from what you sent (unknown segments move to `unknownParts`).
 * - For a figure that came from `encode()`, the API promises an exact round trip:
 *   `decode($encoded->figure)->figure === $encoded->figure`.
 */

use Furni\Client;
use Furni\Enums\Gender;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\InvalidSpecException;
use Furni\Furni;
use Furni\Hotel;

require_once dirname(__DIR__).'/vendor/autoload.php';

// A test may provide $client; a real page just creates it. No key is needed for figures.
$client = isset($client) && $client instanceof Client ? $client : Furni::client();

$nl = $client->hotel(Hotel::NL)->figures();                    // item names in Dutch

try {
    $encoded = $nl->encode(
        ['clothing_harajukuhair' => [45], 'shirt_basic', 'trousers_basic'],
        gender: Gender::Male,
    );
} catch (InvalidSpecException) {
    echo "None of those items can be worn.\n";

    return;
}

echo "Figure: {$encoded->figure}\n";
foreach ($encoded->parts as $part) {
    $item = match (true) {
        $part->furni !== null => "{$part->furni->name} ({$part->furni->id})",
        $part->furniCandidates !== [] => 'one of '.implode(', ', array_map(static fn($ref): string => $ref->id, $part->furniCandidates)),
        default => '(base body)',
    };
    $colours = match (true) {
        $part->colors === null => 'colour unknown',
        $part->colors === [] => 'no colour',
        default => '#'.implode(', #', $part->colors),
    };
    echo '  '.($part->partName ?? $part->part).": {$item}, {$colours}\n";
}
foreach ($encoded->unresolved as $classname) {
    echo "  Could not wear {$classname}\n";
}

$decoded = $client->figures()->decode($encoded->figure);
echo $decoded->figure === $encoded->figure ? "Round trip: exact\n" : "Round trip: DIFFERENT (please report)\n";

try {
    $client->figures()->decode('this is not a figure');
} catch (InvalidParameterException $e) {
    echo "Rejected: {$e->param()} is not a figure string\n";
}
