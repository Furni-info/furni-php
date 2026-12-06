<?php

declare(strict_types=1);

/*
 * Sample mode only: a stand-in for Furni.info's render routes, so every picture on the site has
 * somewhere to load from with no network. It draws a labelled placeholder (an SVG) from the URL the
 * SDK built, so changing an option visibly changes the picture. It is not the renderer: the real
 * routes draw furni, avatars and rooms. Paths it answers, after /render-sample.php:
 *   /render/furni/{classname}[@Nx].{ext}   /render/avatar/{figure}[@Nx].{ext}   /render/user/{name}[@Nx].{ext}
 *   /render/furni/{classname}/room   /render/clothing/{classname}   /render/outfit   /render/part/{type}/{id}
 *   /render/room   /render/room/{id}   /badges/{code}/image
 */

require __DIR__.'/../bootstrap.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
if (! is_fixture_mode()) {
    http_response_code(404);
    header('Content-Type: text/plain');
    echo 'The sample renderer exists in sample mode only.';
    exit;
}

$path = $_SERVER['PATH_INFO'] ?? '';
$path = is_string($path) ? $path : '';
if (preg_match('~^/(render/(furni|avatar|user|clothing|outfit|part|room)|badges)((?:/[^/]+)*)$~', $path, $m) !== 1 || str_contains($path, '..')) {
    http_response_code(404);
    header('Content-Type: image/svg+xml');
    header('X-Error: not-found');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>';
    exit;
}
$kind = $m[1] === 'badges' ? 'badge' : $m[2];
$tail = trim($m[3], '/');
$last = $tail === '' ? '' : (string) preg_replace('~(?:@\dx)?\.(?:webp|png|apng|gif)$~', '', rawurldecode((string) basename($tail)));
$scale = preg_match('~@(\d)x\.~', $tail, $s) === 1 ? (int) $s[1] : 1;
$format = preg_match('~\.(webp|png|apng|gif)$~', $tail, $f) === 1 ? $f[1] : 'webp';
$hue = crc32($kind.$last) % 360;
$head = $kind === 'avatar' || $kind === 'user';
$opts = [];
foreach (['dir', 'direction', 'head', 'state', 'headonly', 'gesture', 'action', 'effect', 'frame', 'feet', 'skin', 'gifalpha', 'shadow'] as $name) {
    if (isset($_GET[$name]) && is_string($_GET[$name]) && preg_match('~^[\w.=,\-]{1,40}$~', $_GET[$name]) === 1) {
        $opts[] = $name.'='.$_GET[$name];
    }
}
$w = ($head ? 54 : 110) * $scale;
$h = ($head ? 62 : 110) * $scale;
$label = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_XML1);
$lines = [$kind.($last !== '' ? ': '.mb_substr($last, 0, 22) : ''), ...array_map(static fn(string $o): string => mb_substr($o, 0, 22), array_slice($opts, 0, 4)), ($format !== 'webp' ? $format.' (animated in the real renderer)' : 'still').($scale > 1 ? ' @'.$scale.'x' : '')];
$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'
    .'<rect width="100%" height="100%" rx="'.(8 * $scale).'" fill="hsl('.$hue.' 40% 22%)" stroke="hsl('.$hue.' 50% 45%)"/>'
    .'<circle cx="50%" cy="'.(int) ($h * 0.32).'" r="'.(int) (min($w, $h) * ($head ? 0.22 : 0.16)).'" fill="hsl('.$hue.' 55% 62%)"/>';
foreach ($lines as $i => $line) {
    $svg .= '<text x="50%" y="'.(int) ($h * (0.62 + 0.09 * $i)).'" text-anchor="middle" font-family="monospace" font-size="'.max(6, (int) ($w / 13)).'" fill="hsl('.$hue.' 60% 90%)">'.$label($line).'</text>';
}
$svg .= '<text x="50%" y="'.($h - 4).'" text-anchor="middle" font-family="monospace" font-size="'.max(5, (int) ($w / 18)).'" fill="hsl('.$hue.' 20% 70%)">sample</text></svg>';

header('Content-Type: image/svg+xml');
header('Cache-Control: no-store');
header('X-Render-Sample: 1');
echo $svg;
