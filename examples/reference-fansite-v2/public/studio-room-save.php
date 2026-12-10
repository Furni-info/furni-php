<?php

declare(strict_types=1);

/*
 * Saves a studio room: POST /studio-room-save.php
 *
 * The one keyed write on this site (composedRooms()->create(), cost 3, a secret key). It is off unless
 * the operator sets FURNI_STUDIO_SAVE=1, and then it answers only a form on this site's own page: the
 * request's Origin must be this host and its token must match the cookie.
 */

require __DIR__.'/../bootstrap.php';

$refusal = studio_post_refusal(site_config()['studio_save'], $_SERVER, $_POST, $_COOKIE);
if ($refusal !== null) {
    http_response_code($refusal === 'off' ? 404 : ($refusal === 'method' ? 405 : 403));
    header('Content-Type: text/plain; charset=utf-8');
    echo $refusal === 'off' ? 'Saving is switched off on this site.' : 'This request didn’t come from this site’s own page.';
    exit;
}

guard_admit_write();

/** @var array<string, mixed> $in */
$in = array_filter($_POST, static fn(mixed $v): bool => is_string($v));
$room = studio_room($in);

// [how-this-page-works]
$slug = $room['spec'] === null ? 'refused' : studio_save_room(furni_client(), $room['spec'], 'Studio room');
// [/how-this-page-works]

header('Location: '.url('/studio-room.php', studio_room_query($in) + ['notice' => $slug]), true, 303);
exit;
