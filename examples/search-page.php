<?php

declare(strict_types=1);

/**
 * A furni search page in plain PHP: `search-page.php?q=angel`.
 *
 * - `search()` is ranked and bounded (15 matches by default, at most 25): the right tool for a
 *   search box. To walk the whole catalogue use `->furni()->stream()` instead.
 * - `with(FurniData::Revisions)` asks for each match's revision history. The SDK fetches the
 *   matches first, then the histories together, and serves repeats from its cache: you write no
 *   loop and no concurrency code.
 * - Everything shown comes from the API, so it is escaped before it goes into the HTML.
 *
 * Needs an API key: `FURNI_API_KEY=... php -S localhost:8000 examples/search-page.php`
 */

use Furni\Client;
use Furni\Exceptions\FurniException;
use Furni\Furni;
use Furni\FurniData;
use Furni\Hotel;

require_once dirname(__DIR__).'/vendor/autoload.php';

// A test may provide $client; a real page creates it once and reuses it.
$client = isset($client) && $client instanceof Client ? $client : Furni::client((string) getenv('FURNI_API_KEY'));
$e = static fn(?string $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');

$q = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');

echo '<form><input name="q" value="'.$e($q).'"> <button>Search</button></form>';

if (mb_strlen($q) < 2) {
    echo '<p>Type at least two characters.</p>';

    return;
}

try {
    $matches = $client->hotel(Hotel::COM)->furni()->search($q)->with(FurniData::Revisions)->list();
} catch (FurniException $error) {
    echo '<p>Search is unavailable right now.</p>';            // log $error->getMessage() for yourself

    return;
}

if ($matches->isEmpty()) {
    echo '<p>No furni matched “'.$e($q).'”.</p>';

    return;
}

echo '<ul>';
foreach ($matches as $match) {
    printf(
        '<li><a href="detail-page.php?classname=%s">%s</a> <small>%s · matched “%s” · %d revision(s), %d redrawn</small></li>',
        rawurlencode($match->classname),
        $e($match->name),
        $e($match->category),
        $e($match->matchedName),
        count($match->revisions),
        $match->revisions->redrawCount,
    );
}
echo '</ul>';
