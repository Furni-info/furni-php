<?php

declare(strict_types=1);

/*
 * Deletes a stored studio room: POST /studio-room-delete.php
 *
 * composedRooms()->delete() (cost 1, a secret key). Same switch and same checks as saving.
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

// [how-this-page-works]
$id = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
$slug = studio_delete_room(furni_client(), $id);
// [/how-this-page-works]

header('Location: '.url('/studio-room.php', ['notice' => $slug]), true, 303);
exit;
