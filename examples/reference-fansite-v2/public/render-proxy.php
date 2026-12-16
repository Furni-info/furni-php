<?php

declare(strict_types=1);

/*
 * An image proxy, for testing behind Cloudflare Access only: /render-proxy.php/render/furni/throne.webp
 *
 * A browser can't send the Access headers a protected API host needs, so it can't load a render from
 * there directly. With `'render_proxy' => true` (live mode), picture addresses point here instead, and this
 * route fetches the image server-side through the SDK (render()->fetchPath(), keyless) and sends it on.
 * It is not an open proxy: the SDK accepts only /render/*, /badges/{code}/image, on the API's own host. In
 * production the pictures point straight at the API, and this route is off. It has its own, generous
 * per-visitor bucket (a page of thumbnails is dozens of pictures), spends no key or API budget, and
 * keeps what it fetched on disk for a day.
 */

require __DIR__.'/../bootstrap.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
if (! site_config()['render_proxy']) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'The image proxy is switched off.';
    exit;
}
if (! in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

// [how-this-page-works]
$path = is_string($_SERVER['PATH_INFO'] ?? null) ? $_SERVER['PATH_INFO'] : '';
$query = is_string($_SERVER['QUERY_STRING'] ?? null) && $_SERVER['QUERY_STRING'] !== '' ? '?'.$_SERVER['QUERY_STRING'] : '';
$match = is_string($_SERVER['HTTP_IF_NONE_MATCH'] ?? null) ? $_SERVER['HTTP_IF_NONE_MATCH'] : null;
$answer = render_proxy_cached(furni_render_client(), $path.$query, $match, (getenv('FURNI_CLUB_RENDER_CACHE_DIR') ?: site_config()['var_dir'].'/render-cache'));
// [/how-this-page-works]

http_response_code($answer['status']);
foreach ($answer['headers'] as $name => $value) {
    header($name.': '.$value);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
    echo $answer['body'];
}
