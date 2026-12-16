<?php

declare(strict_types=1);

/*
 * What the room editor needs to know about one furni: /studio-room-furni.php?cn=throne
 *
 * A fixed answer of named fields (footprint, directions, states, a still picture per direction) for one
 * classname that passed the studio's classname check. It is not a pass-through: nothing of the API's
 * answer is relayed but those fields, and a name that fails the check costs no request at all.
 */

require __DIR__.'/../bootstrap.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');

/** @var array<string, mixed> $in */
$in = array_filter($_GET, static fn(mixed $v): bool => is_string($v));
$classname = studio_opt($in, 'cn', 100) ?? '';
$config = site_config();

if ($config['image_source'] !== 'render' || ! studio_grid_classname($classname)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid-classname']);
    exit;
}

// [how-this-page-works]
$meta = studio_room_furni_meta(furni_client(), $classname, $config['render_base']);
// [/how-this-page-works]
if ($meta === null) {
    http_response_code(404);
    echo json_encode(['error' => 'not-found']);
    exit;
}
// Directions are numbers, so cast: a lone direction 0 must still be an object keyed "0", never a list.
$meta['still'] = (object) $meta['still'];
echo json_encode($meta, JSON_UNESCAPED_SLASHES);
