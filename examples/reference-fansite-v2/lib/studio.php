<?php

declare(strict_types=1);

/*
 * The Render studio's engine: options from a GET query in, an image URL and the PHP that builds it
 * out. Nothing here makes a request: the visitor's browser loads the image, keyless, from the URL the
 * SDK's render() builders made. A value the SDK or the contract rejects is said in words, never a
 * broken image. Vocabularies are the contract's closed sets; effects and skins
 * are open, so they are free text.
 */

use Furni\Client;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\QuotaExceededException;
use Furni\Exceptions\SecretKeyRequiredException;
use Furni\Render\Action;
use Furni\Render\Composed\ComposedRoom;
use Furni\Render\Gesture;
use Furni\Render\GifAlpha;
use Furni\Render\Render;
use Furni\Render\RenderFormat;
use Furni\Render\RenderImage;
use Furni\Render\RenderUrl;
use Furni\Render\Room\FloorItem;
use Furni\Render\Room\RoomSpec;
use Furni\Render\StateToken;

const STUDIO_GESTURES = ['sml' => 'smile', 'sad' => 'sad', 'agr' => 'angry', 'srp' => 'surprised', 'spk' => 'speaking', 'eyb' => 'eyes closed'];
const STUDIO_ACTIONS = ['std' => 'standing', 'wlk' => 'walking', 'sit' => 'sitting', 'lay' => 'lying', 'dance' => 'dancing', 'wav' => 'waving', 'respect' => 'respect'];
/**
 * One action token as the value the builder takes and the PHP that makes it: a posture is an
 * Action constant, a numbered one (sig, crr, drk, wlk) is the matching builder.
 *
 * @return array{string, string}
 */
function studio_action(string $token): array
{
    $constants = ['std' => 'STAND', 'wlk' => 'WALK', 'sit' => 'SIT', 'lay' => 'LAY', 'dance' => 'DANCE', 'wav' => 'WAVE', 'respect' => 'RESPECT'];
    if (in_array($token, Action::KNOWN, true)) {
        return [$token, 'Action::'.$constants[$token]];
    }
    if (preg_match('~^(sig|crr|drk|wlk)=(\d{1,3})$~', $token, $m) === 1) {
        $n = (int) $m[2];
        $call = ['sig' => 'sign', 'crr' => 'carry', 'drk' => 'drink', 'wlk' => 'walkFrame'][$m[1]];

        return [match ($m[1]) {
            'sig' => Action::sign($n),
            'crr' => Action::carry($n),
            'drk' => Action::drink($n),
            default => Action::walkFrame($n),
        }, 'Action::'.$call.'('.$n.')'];
    }

    throw new InvalidArgumentException('An action is one of '.implode(', ', Action::KNOWN).', or sig=N, crr=N, drk=N, wlk=N with a number.');
}

/** A look to start from: ordinary figure parts. */
const STUDIO_FIGURE = 'hr-100-61.hd-180-1.ch-210-66.lg-270-82.sh-290-80';

/**
 * What a render looks like for a set of options.
 *
 * @phpstan-type Studio array{url: ?string, still: ?string, code: string, error: ?string, animated: bool}
 */

/**
 * One string option from the query, or null when absent or empty.
 *
 * @param array<string, mixed> $in
 */
function studio_opt(array $in, string $name, int $max = 80): ?string
{
    $value = $in[$name] ?? null;

    return is_string($value) && $value !== '' && mb_strlen($value) <= $max ? $value : null;
}

/**
 * An integer option within a range, or null when absent; a bad one is said, not guessed.
 *
 * @param array<string, mixed> $in
 */
function studio_int(array $in, string $name, int $min, int $max, string $label): ?int
{
    $raw = studio_opt($in, $name, 6);
    if ($raw === null) {
        return null;
    }
    if (preg_match('~^-?\d+$~', $raw) !== 1 || (int) $raw < $min || (int) $raw > $max) {
        throw new InvalidArgumentException($label.' is a whole number from '.$min.' to '.$max.'.');
    }

    return (int) $raw;
}

/**
 * Applies the shared still-or-animation choice and the scale to a builder, with the code line that
 * does it. The default is a still webp: an animation is an explicit apng or gif.
 *
 * @template T of RenderUrl
 *
 * @param T                    $render
 * @param array<string, mixed> $in
 * @param list<string>         $code
 *
 * @return array{T, bool}
 */
function studio_finish(RenderUrl $render, array $in, array &$code): array
{
    $scale = studio_int($in, 'scale', 1, 4, 'The size');
    if ($scale !== null && $scale > 1) {
        $render = $render->scale($scale);
        $code[] = '->scale('.$scale.')';
    }
    $animation = studio_opt($in, 'anim', 6);
    if ($animation !== null && ! in_array($animation, ['webp', 'apng', 'gif'], true)) {
        throw new InvalidArgumentException('An image is a still webp, or an animated apng or gif.');
    }
    $animated = $animation === 'apng' || $animation === 'gif';
    if ($animated) {
        $render = $render->format(RenderFormat::from($animation));
        $code[] = '->format(RenderFormat::'.ucfirst($animation).')';
    }

    return [$render, $animated];
}

/**
 * The avatar studio's picture.
 *
 * @param array<string, mixed> $in
 *
 * @return array{url: ?string, still: ?string, code: string, error: ?string, animated: bool}
 */
function studio_avatar(array $in, string $base): array
{
    $figure = studio_opt($in, 'figure', 200) ?? STUDIO_FIGURE;
    $code = ['$client->render()->avatar(\''.addslashes($figure).'\')'];
    try {
        $r = Render::at($base)->avatar($figure);
        if (($d = studio_int($in, 'dir', 0, 7, 'The body direction')) !== null) {
            $r = $r->direction($d);
            $code[] = '->direction('.$d.')';
        }
        if (($d = studio_int($in, 'head', 0, 7, 'The head direction')) !== null) {
            $r = $r->headDirection($d);
            $code[] = '->headDirection('.$d.')';
        }
        $gesture = studio_opt($in, 'gesture', 8);
        if ($gesture !== null) {
            $mode = Gesture::tryFrom($gesture) ?? throw new InvalidArgumentException('A gesture is one of '.implode(', ', array_keys(STUDIO_GESTURES)).'.');
            $r = $r->gesture($mode);
            $code[] = '->gesture(Gesture::'.$mode->name.')';
        }
        $action = studio_opt($in, 'action', 60);
        if ($action !== null) {
            $tokens = [];
            $calls = [];
            foreach (array_values(array_filter(array_map('trim', explode(',', $action)))) as $token) {
                [$value, $call] = studio_action($token);
                $tokens[] = $value;
                $calls[] = $call;
            }
            $r = $r->action(...$tokens);
            $code[] = '->action('.implode(', ', $calls).')';
        }
        $effect = studio_opt($in, 'effect', 40);
        if ($effect !== null) {
            if (preg_match('~^[\w.\-]{1,40}$~', $effect) !== 1) {
                throw new InvalidArgumentException('An effect is an id or a name: letters, digits, dots, dashes and underscores.');
            }
            $r = $r->effect($effect);
            $code[] = '->effect(\''.$effect.'\')';
        }
        if (($d = studio_int($in, 'frame', 0, 999, 'The frame')) !== null) {
            $r = $r->frame($d);
            $code[] = '->frame('.$d.')';
        }
        if (($d = studio_int($in, 'feet', 0, 40, 'The feet')) !== null) {
            $r = $r->feet($d);
            $code[] = '->feet('.$d.')';
        }
        $skin = studio_opt($in, 'skin', 12);
        if ($skin !== null) {
            if (preg_match('~^[0-9A-Za-z]{1,8}$~', $skin) !== 1) {
                throw new InvalidArgumentException('A skin is a palette id or six hex digits.');
            }
            $r = $r->skin($skin);
            $code[] = '->skin(\''.$skin.'\')';
        }
        if (studio_opt($in, 'headonly', 2) === '1') {
            $r = $r->headOnly();
            $code[] = '->headOnly()';
        }
        $alpha = studio_opt($in, 'alpha', 10);
        if ($alpha !== null) {
            $mode = GifAlpha::tryFrom($alpha) ?? throw new InvalidArgumentException('GIF transparency is dither or threshold.');
            $r = $r->gifAlpha($mode);
            $code[] = '->gifAlpha(GifAlpha::'.ucfirst($alpha).')';
        }
        [$r, $animated] = studio_finish($r, $in, $code);
        $still = $animated ? str_replace(['.apng', '.gif'], '.webp', $r->url()) : $r->url();
        $code[] = '->url();';

        return ['url' => $r->url(), 'still' => $still, 'code' => studio_code($code), 'error' => null, 'animated' => $animated];
    } catch (InvalidArgumentException $e) {
        return ['url' => null, 'still' => null, 'code' => '', 'error' => $e->getMessage(), 'animated' => false];
    }
}

/**
 * The furni viewer's picture.
 *
 * @param array<string, mixed> $in
 *
 * @return array{url: ?string, still: ?string, code: string, error: ?string, animated: bool}
 */
function studio_furni(array $in, string $base): array
{
    $classname = studio_opt($in, 'cn', 100) ?? 'throne';
    $code = ['$client->render()->furni(\''.addslashes($classname).'\')'];
    try {
        if (preg_match('~^[\w.*\-]{1,100}$~', $classname) !== 1) {
            throw new InvalidArgumentException('A classname is letters, digits, dots, dashes, underscores and *.');
        }
        $r = Render::at($base)->furni($classname);
        if (($d = studio_int($in, 'dir', 0, 7, 'The direction')) !== null) {
            $r = $r->direction($d);
            $code[] = '->direction('.$d.')';
        }
        $state = studio_opt($in, 'state', 30);
        if ($state !== null) {
            if (preg_match('~^[\w\-]{1,30}$~', $state) !== 1) {
                throw new InvalidArgumentException('A state is a name like idle or active, or a number.');
            }
            $token = StateToken::tryFrom($state);
            $r = $r->state($token ?? (ctype_digit($state) ? (int) $state : $state));
            $code[] = '->state('.($token !== null ? 'StateToken::'.$token->name : (ctype_digit($state) ? $state : '\''.$state.'\'')).')';
        }
        if (($d = studio_int($in, 'frame', 0, 999, 'The frame')) !== null) {
            $r = $r->frame($d);
            $code[] = '->frame('.$d.')';
        }
        if (studio_opt($in, 'shadow', 2) === '0') {
            $r = $r->shadow(false);
            $code[] = '->shadow(false)';
        }
        $alpha = studio_opt($in, 'alpha', 10);
        if ($alpha !== null) {
            $mode = GifAlpha::tryFrom($alpha) ?? throw new InvalidArgumentException('GIF transparency is dither or threshold.');
            $r = $r->gifAlpha($mode);
            $code[] = '->gifAlpha(GifAlpha::'.ucfirst($alpha).')';
        }
        [$r, $animated] = studio_finish($r, $in, $code);
        $still = $animated ? str_replace(['.apng', '.gif'], '.webp', $r->url()) : $r->url();
        $code[] = '->url();';

        return ['url' => $r->url(), 'still' => $still, 'code' => studio_code($code), 'error' => null, 'animated' => $animated];
    } catch (InvalidArgumentException $e) {
        return ['url' => null, 'still' => null, 'code' => '', 'error' => $e->getMessage(), 'animated' => false];
    }
}

/**
 * The code lines as the snippet a reader can paste: one call per line.
 *
 * @param list<string> $lines
 */
function studio_code(array $lines, string $prefix = '$url = '): string
{
    return $prefix.implode("\n    ", $lines);
}

/**
 * The picture itself: a still, or an animation that gives way to the still for a visitor who asks
 * for less motion. The URL is shown beside it, because the URL is the whole point.
 *
 * @param array{url: ?string, still: ?string, code: string, error: ?string, animated: bool} $studio
 */
function studio_picture(array $studio, string $alt): string
{
    if ($studio['url'] === null) {
        return '<p class="avail avail--not-covered" role="status">'.e($studio['error'] ?? 'No picture.').'</p>';
    }
    $img = '<img class="studio__img" src="'.e($studio['url']).'" alt="'.e($alt).'" data-fallback>';
    $picture = $studio['animated'] && $studio['still'] !== null
        ? '<picture><source media="(prefers-reduced-motion: reduce)" srcset="'.e($studio['still']).'">'.$img.'</picture>'
        : $img;

    return '<div class="studio__stage">'.$picture.'</div>'
        .'<p class="note">The picture is loaded by your browser from this address; no key is involved:</p>'
        .'<p><code class="studio__url">'.e($studio['url']).'</code></p>'
        .($studio['animated'] ? '<p class="note">An animation is an explicit choice (apng or gif). The default webp is always a still, and a visitor who asks for less motion gets the still.</p>' : '')
        .'<p class="note">The PHP that builds it:</p><pre><code>'.e($studio['code']).'</code></pre>';
}

/**
 * The still-or-animation and size controls every studio page shares.
 *
 * @param array<string, mixed> $in
 */
function studio_common_fields(array $in): string
{
    $get = static fn(string $k, string $d): string => is_string($in[$k] ?? null) && $in[$k] !== '' ? $in[$k] : $d;

    return form_select('s-scale', 'scale', 'Size', $get('scale', '1'), ['1' => '1×', '2' => '2× (@2x)', '3' => '3×', '4' => '4×'])
        .form_select('s-anim', 'anim', 'Image', $get('anim', 'webp'), ['webp' => 'Still (webp)', 'apng' => 'Animated (apng)', 'gif' => 'Animated (gif)'], 'A still is the default.')
        .form_select('s-alpha', 'alpha', 'GIF transparency', $get('alpha', ''), ['' => 'Server default', 'dither' => 'Dither', 'threshold' => 'Threshold'], 'Only for a gif.');
}

/** A studio page's note when pictures aren't set to the render source: the studio draws nothing else. */
function studio_needs_render(): ?string
{
    return site_config()['image_source'] === 'render' ? null : 'The studio draws with the render routes, so it needs the pictures set to “render” (config `images`). Until the /v1 renders are live, it is a sample-mode page.';
}

// ---- rooms ----------------------------------------------------------------------------------------

/** Room presets: a plan (rows of tile heights, x = no tile), the door, the decor and the items. */
const STUDIO_ROOMS = [
    'lounge' => [
        'label' => 'A small lounge',
        'plan' => "xxxxxxx\nx00000x\nx00000x\nx00000x\nx00000x\nxxxxxxx",
        'door' => '1,1',
        'floor' => '111',
        'wall' => '201',
        'items' => "throne 3 2 2\nthrone 5 4 4",
    ],
    'empty' => [
        'label' => 'An empty room',
        'plan' => "xxxxx\nx000x\nx000x\nxxxxx",
        'door' => '1,1',
        'floor' => '',
        'wall' => '',
        'items' => '',
    ],
];
/** What the public studio accepts: a demo, not a room editor. The API's own limits are far larger. */
const STUDIO_ROOM_MAX_ROWS = 24;
const STUDIO_ROOM_MAX_ITEMS = 20;

/**
 * A room spec from the form's fields, with the PHP that builds it. A mistake is a sentence.
 *
 * @param array<string, mixed> $in
 *
 * @return array{spec: ?RoomSpec, code: string, json: ?string, error: ?string, rows: list<string>, items: list<array{string, int, int}>}
 */
function studio_room(array $in): array
{
    $empty = ['spec' => null, 'code' => '', 'json' => null, 'rows' => [], 'items' => []];
    $preset = STUDIO_ROOMS[studio_opt($in, 'preset', 12) ?? ''] ?? STUDIO_ROOMS['lounge'];
    $field = static fn(string $name, string $default): string => array_key_exists($name, $in) && is_string($in[$name]) ? $in[$name] : $default;
    try {
        $plan = trim(str_replace("\r", '', $field('plan', $preset['plan'])));
        $rows = array_values(array_filter(array_map('trim', explode("\n", $plan)), static fn(string $r): bool => $r !== ''));
        if ($rows === [] || count($rows) > STUDIO_ROOM_MAX_ROWS || max(array_map('strlen', $rows)) > STUDIO_ROOM_MAX_ROWS) {
            throw new InvalidArgumentException('The plan is 1 to '.STUDIO_ROOM_MAX_ROWS.' rows of at most '.STUDIO_ROOM_MAX_ROWS.' tiles here.');
        }
        foreach ($rows as $row) {
            if (preg_match('~^[x0-9a-v]+$~i', $row) !== 1) {
                throw new InvalidArgumentException('A plan row is x (no tile) or a tile height: 0 to 9, then a to v.');
            }
        }
        $code = ['RoomSpec::plan('.studio_php_list($rows).')'];
        $spec = RoomSpec::plan($rows);

        $door = trim($field('door', $preset['door']));
        if ($door !== '') {
            if (preg_match('~^(\d{1,2})\s*,\s*(\d{1,2})$~', $door, $m) !== 1) {
                throw new InvalidArgumentException('The door is a tile, as x,y: for example 1,1.');
            }
            $spec = $spec->withDoor((int) $m[1], (int) $m[2]);
            $code[] = '->withDoor('.(int) $m[1].', '.(int) $m[2].')';
        }
        $decor = [];
        foreach (['floor' => 'floor', 'wall' => 'wallpaper', 'land' => 'landscape'] as $name => $key) {
            $value = trim($field($name, $name === 'land' ? '' : $preset[$name]));
            if ($value !== '') {
                if (preg_match('~^[0-9.]{1,10}$~', $value) !== 1) {
                    throw new InvalidArgumentException('A floor, wallpaper or landscape is an official id, such as 111 or 0.0.');
                }
                $decor[$key] = $value;
            }
        }
        if ($decor !== []) {
            $spec = $spec->withDecor($decor['floor'] ?? null, $decor['wallpaper'] ?? null, $decor['landscape'] ?? null);
            $code[] = '->withDecor('.implode(', ', array_map(static fn(string $k, string $v): string => $k.': \''.$v.'\'', array_keys($decor), $decor)).')';
        }
        $height = trim($field('wallh', ''));
        if ($height !== '') {
            if (preg_match('~^\d{1,2}(?:\.\d)?$~', $height) !== 1) {
                throw new InvalidArgumentException('The wall height is a number, such as 2.5.');
            }
            $spec = $spec->withWallHeight((float) $height);
            $code[] = '->withWallHeight('.(float) $height.')';
        }
        if (studio_opt($in, 'hidewalls', 2) === '1') {
            $spec = $spec->withWalls(true);
            $code[] = '->withWalls(hidden: true)';
        }
        $items = [];
        $lines = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $field('items', $preset['items'])))), static fn(string $l): bool => $l !== ''));
        if (count($lines) > STUDIO_ROOM_MAX_ITEMS) {
            throw new InvalidArgumentException('Up to '.STUDIO_ROOM_MAX_ITEMS.' items here.');
        }
        foreach ($lines as $line) {
            if (preg_match('~^([\w.*\-]{1,100})\s+(\d{1,2})\s+(\d{1,2})(?:\s+(\d))?(?:\s+([\w\-]{1,30}))?$~', $line, $m) !== 1) {
                throw new InvalidArgumentException('An item line is: classname x y [direction] [state], for example “throne 3 2 2 active”.');
            }
            $dir = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : null;
            $state = $m[5] ?? null;
            $spec = $spec->withItem(new FloorItem($m[1], (int) $m[2], (int) $m[3], dir: $dir, state: $state));
            $code[] = '->withItem(new FloorItem(\''.$m[1].'\', '.(int) $m[2].', '.(int) $m[3].($dir !== null ? ', dir: '.$dir : '').($state !== null ? ', state: \''.$state.'\'' : '').'))';
            $items[] = [$m[1], (int) $m[2], (int) $m[3]];
        }

        return ['spec' => $spec, 'code' => studio_code($code, '$spec = '), 'json' => $spec->toJson(), 'error' => null, 'rows' => $rows, 'items' => $items];
    } catch (InvalidArgumentException $e) {
        return ['error' => $e->getMessage()] + $empty;
    }
}

/**
 * A PHP array literal of short strings.
 *
 * @param list<string> $items
 */
function studio_php_list(array $items): string
{
    return '['.implode(', ', array_map(static fn(string $i): string => '\''.$i.'\'', $items)).']';
}

/**
 * The form fields a room page keeps in its own address, so the picture's address can carry them.
 *
 * @param array<string, mixed> $in
 *
 * @return array<string, string>
 */
function studio_room_query(array $in): array
{
    $out = [];
    foreach (['preset', 'plan', 'door', 'floor', 'wall', 'land', 'wallh', 'hidewalls', 'items'] as $name) {
        if (is_string($in[$name] ?? null) && $in[$name] !== '') {
            $out[$name] = $in[$name];
        }
    }

    return $out;
}

/**
 * The sample-mode stand-in for a room render: the plan's tiles and the items' places, drawn flat and
 * labelled. The real renderer draws the room; this is only so the form has something to change.
 *
 * @param list<string>                     $rows
 * @param list<array{string, int, int}> $items
 */
function studio_room_placeholder(array $rows, array $items): string
{
    $tile = 24;
    $w = max([1, ...array_map('strlen', $rows)]) * $tile + 20;
    $h = count($rows) * $tile + 36;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'"><rect width="100%" height="100%" rx="8" fill="#1d2230"/>';
    foreach ($rows as $y => $row) {
        foreach (str_split($row) as $x => $char) {
            if (strtolower($char) !== 'x') {
                $svg .= '<rect x="'.(10 + $x * $tile).'" y="'.(10 + $y * $tile).'" width="'.($tile - 2).'" height="'.($tile - 2).'" fill="#3a4a6b"/>';
            }
        }
    }
    foreach ($items as [$name, $x, $y]) {
        $svg .= '<circle cx="'.(10 + $x * $tile + $tile / 2 - 1).'" cy="'.(10 + $y * $tile + $tile / 2 - 1).'" r="8" fill="#e8b04b"><title>'.htmlspecialchars($name, ENT_QUOTES | ENT_XML1).'</title></circle>';
    }

    return $svg.'<text x="'.($w / 2).'" y="'.($h - 10).'" text-anchor="middle" font-family="monospace" font-size="11" fill="#9aa4bd">sample: the real renderer draws the room</text></svg>';
}

/**
 * Draws a spec by posting it to the render route: keyless, nothing stored, and the image comes back.
 * The key is never offered (`useKey` stays false), so this works for any visitor and can't spend quota.
 */
function studio_room_fetch(Client $client, RoomSpec $spec): RenderImage
{
    $render = $client->render();

    return $render->fetch($render->postedRoom($spec));
}

// ---- saved rooms: the one keyed write, behind an operator switch -------------------------------------

/** How many rooms this demo keeps stored at once, so it can never run the app's stored-room quota dry. */
const STUDIO_SAVED_MAX = 8;
/** The custom id every demo room is stored under, so the list is this demo's rooms and nothing else. */
const STUDIO_CUSTOM_ID = 'furni-club-studio';

/**
 * The anti-forgery token for the save and delete forms: a random value kept in a same-site cookie and
 * repeated in the form. A page on another site can't read the cookie, and its form post doesn't carry it.
 */
function studio_csrf_token(): string
{
    $current = $_COOKIE['studio_csrf'] ?? null;
    if (is_string($current) && preg_match('~^[0-9a-f]{32}$~', $current) === 1) {
        return $current;
    }
    $token = bin2hex(random_bytes(16));
    setcookie('studio_csrf', $token, ['path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => ($_SERVER['HTTPS'] ?? '') !== '']);
    $_COOKIE['studio_csrf'] = $token;

    return $token;
}

/**
 * Whether a POST may change anything: saving is on, the request comes from this site's own page (its
 * Origin, or failing that its Referer, is this host) and carries the token that matches the cookie.
 * The slug says why not; null is fine.
 *
 * @param array<array-key, mixed> $server
 * @param array<array-key, mixed> $post
 * @param array<array-key, mixed> $cookie
 */
function studio_post_refusal(bool $enabled, array $server, array $post, array $cookie): ?string
{
    if (! $enabled) {
        return 'off';
    }
    if (($server['REQUEST_METHOD'] ?? '') !== 'POST') {
        return 'method';
    }
    $host = is_string($server['HTTP_HOST'] ?? null) ? $server['HTTP_HOST'] : '';
    $origin = is_string($server['HTTP_ORIGIN'] ?? null) ? $server['HTTP_ORIGIN'] : '';
    $referer = is_string($server['HTTP_REFERER'] ?? null) ? $server['HTTP_REFERER'] : '';
    $from = $origin !== '' ? $origin : $referer;
    if ($host === '' || $from === '' || parse_url($from, PHP_URL_HOST) === null || (parse_url($from, PHP_URL_HOST).(parse_url($from, PHP_URL_PORT) !== null ? ':'.parse_url($from, PHP_URL_PORT) : '')) !== $host) {
        return 'origin';
    }
    $token = $post['token'] ?? null;
    $kept = $cookie['studio_csrf'] ?? null;
    if (! is_string($token) || ! is_string($kept) || $token === '' || ! hash_equals($kept, $token)) {
        return 'token';
    }

    return null;
}

/** What a save or delete says afterwards, by slug (nothing else is ever put in the address). */
function studio_notice(string $slug): ?string
{
    return [
        'saved' => 'Saved. This room is now stored under this app, and its picture has a public address anyone can load.',
        'again' => 'That exact room was already stored, so nothing new was stored.',
        'deleted' => 'Deleted.',
        'full' => 'This demo keeps at most '.STUDIO_SAVED_MAX.' rooms. Delete one first.',
        'refused' => 'That room can’t be saved as it is.',
        'quota' => 'The app’s stored-room quota is full. Delete a room first.',
        'key' => 'Saving needs a secret key; this site is using one that can only read.',
        'missing' => 'That room isn’t stored by this app.',
        'error' => 'Furni.info couldn’t store that just now. Nothing was changed.',
    ][$slug] ?? null;
}

/** The slug for a failure of a keyed room call. */
function studio_failure_slug(Throwable $e): string
{
    return match (true) {
        $e instanceof QuotaExceededException => 'quota',
        $e instanceof SecretKeyRequiredException => 'key',
        $e instanceof \Furni\Exceptions\NotFoundException => 'missing',
        $e instanceof \InvalidArgumentException, $e instanceof \Furni\Exceptions\BadRequestException => 'refused',
        default => 'error',
    };
}

/**
 * This demo's stored rooms, newest first (cost 1).
 *
 * @return list<ComposedRoom>
 */
function studio_saved_rooms(Client $client): array
{
    return $client->composedRooms()->page(customId: STUDIO_CUSTOM_ID, limit: 20)['rooms'];
}

/**
 * Stores a spec under the demo's custom id (cost 3), unless the demo already holds its limit.
 *
 * @return string a notice slug: saved, again, full, or a failure
 */
function studio_save_room(Client $client, RoomSpec $spec, string $title): string
{
    try {
        if (count(studio_saved_rooms($client)) >= STUDIO_SAVED_MAX) {
            return 'full';
        }
        $saved = $client->composedRooms()->create($spec, customId: STUDIO_CUSTOM_ID, meta: ['title' => mb_substr($title, 0, 60)]);

        return $saved->created ? 'saved' : 'again';
    } catch (FurniException | \InvalidArgumentException $e) {
        return studio_failure_slug($e);
    }
}

/** Deletes one stored room (cost 1). @return string a notice slug */
function studio_delete_room(Client $client, string $id): string
{
    if (preg_match('~^[0-9A-Z]{26}$~', $id) !== 1) {
        return 'missing';
    }
    try {
        $client->composedRooms()->delete($id);

        return 'deleted';
    } catch (FurniException $e) {
        return studio_failure_slug($e);
    }
}
