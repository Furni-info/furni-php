<?php

declare(strict_types=1);

/*
 * The room studio's picture: /studio-room-image.php?plan=…&items=…
 *
 * A room's spec is too big for many addresses, so this route sends it in a POST body to the render
 * route (render()->postedRoom()): nothing is stored, it costs nothing, and the image comes back for the
 * <img> that asked. In sample mode it draws a labelled placeholder from the same fields.
 */

use Furni\Exceptions\FurniException;

require __DIR__.'/../bootstrap.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
/** @var array<string, mixed> $in */
$in = array_filter($_GET, static fn(mixed $v): bool => is_string($v));
$room = studio_room($in);

$pixel = static function (int $status, string $slug): never {
    http_response_code($status);
    header('Content-Type: image/svg+xml');
    header('X-Error: '.$slug);
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>';
    exit;
};

if ($room['spec'] === null) {
    $pixel(400, 'invalid-spec');
}
try {
    $scale = studio_room_scale($in);
} catch (InvalidArgumentException) {
    $pixel(400, 'invalid-size');
}
if (is_fixture_mode()) {
    header('Content-Type: image/svg+xml');
    header('Cache-Control: no-store');
    echo studio_room_placeholder($room['rows'], $room['items']);
    exit;
}
if (site_config()['image_source'] !== 'render') {
    $pixel(404, 'not-found');
}

// [how-this-page-works]
try {
    $image = studio_room_fetch(furni_client(), $room['spec'], $scale);
} catch (FurniException $e) {
    log_failure($e);
    $pixel(502, 'upstream-error');
}
// [/how-this-page-works]

header('Content-Type: '.($image->contentType ?? 'application/octet-stream'));
header('Cache-Control: private, max-age=300');
// Where tile (0,0) landed in the picture and at what size, so the editor's overlay lands on the tiles.
$origin = $image->tileOrigin();
if ($origin !== null) {
    header('X-Studio-Origin: '.$origin[0].','.$origin[1]);
    header('X-Studio-Scale: '.($image->scale() ?? $scale));
}
echo $image->bytes;
