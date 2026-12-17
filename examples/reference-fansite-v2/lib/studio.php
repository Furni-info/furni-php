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
use Furni\Data\Furni\VisualMeta;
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
use Furni\Render\Room\WallItem;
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

/** The most tiles one page load asks the render route for; the page says how many more there would be. */
const STUDIO_GRID_MAX = 24;

/**
 * The item's render metadata for the grid, or null when it has none (unknown, not extracted, or the
 * pictures are off). The classname is checked before the call, so a bad one costs no request.
 */
function studio_furni_visual(string $classname, ?Client $client = null): ?VisualMeta
{
    if (! studio_grid_classname($classname)) {
        return null;
    }
    if ($client === null) {
        if (site_config()['image_source'] !== 'render') {
            return null;
        }
        $client = furni_client();
    }
    try {
        return $client->furni()->item($classname)->visual()->get()->visual;
    } catch (FurniException) {
        return null;
    }
}

/** A classname the grid will ask about: it starts with a letter or digit, so never "." or "..". */
function studio_grid_classname(string $classname): bool
{
    return preg_match('~^[A-Za-z0-9][\w.\-]{0,99}$~', $classname) === 1;
}

/**
 * Every picture the render route can make of one furni, as tiles: each direction the item declares ×
 * each state (an animated state is a gif, its still a webp), then the shadow off, each size it has art
 * for, and the flat icon. Each tile carries the SDK code that builds exactly its address. Only the
 * first STUDIO_GRID_MAX are shown; `total` is how many there are.
 *
 * @return array{tiles: list<array{label: string, url: string, still: ?string, code: string, animated: bool}>, total: int, shown: int, error: ?string}
 */
function studio_furni_grid(string $classname, ?VisualMeta $visual, string $base): array
{
    if (! studio_grid_classname($classname)) {
        return ['tiles' => [], 'total' => 0, 'shown' => 0, 'error' => 'A classname starts with a letter or digit, then letters, digits, dots, dashes and underscores.'];
    }
    $directions = $visual !== null && $visual->directions !== null && $visual->directions !== [] ? $visual->directions : [null];
    $states = $visual !== null && $visual->states !== [] ? $visual->states : [null];
    $many = $visual !== null && count($visual->states) > 1;
    $name = static function (?int $stateId) use ($visual): string {
        return match (true) {
            $stateId === null => '',
            ($visual?->semanticStates['idle'] ?? null) === $stateId && ($visual?->semanticStates['active'] ?? null) !== $stateId => 'Idle',
            ($visual?->semanticStates['active'] ?? null) === $stateId && ($visual?->semanticStates['idle'] ?? null) !== $stateId => 'Active',
            default => 'State '.$stateId,
        };
    };

    /** @var list<array{label: string, dir: ?int, state: ?int, animated: bool, shadow: bool, size: ?int, icon: bool}> $variants */
    $variants = [];
    foreach ($directions as $direction) {
        foreach ($states as $state) {
            $stateId = $many && $state !== null ? $state->id : null;
            $label = implode(' · ', array_filter([$direction !== null ? 'Direction '.$direction : 'Default', $name($stateId)], static fn(string $l): bool => $l !== ''));
            $variants[] = ['label' => $label, 'dir' => $direction, 'state' => $stateId, 'animated' => $state !== null && $state->animated, 'shadow' => true, 'size' => null, 'icon' => false];
        }
    }
    $first = $variants[0];
    $variants[] = ['label' => 'No shadow', 'shadow' => false] + $first;
    foreach ($visual !== null ? $visual->sizes : [] as $size) {
        $variants[] = ['label' => 'Art size '.$size, 'size' => $size] + $first;
    }
    if ($visual !== null && $visual->icon) {
        $variants[] = ['label' => 'Icon', 'icon' => true, 'animated' => false] + $first;
    }

    $tiles = [];
    foreach (array_slice($variants, 0, STUDIO_GRID_MAX) as $v) {
        $r = Render::at($base)->furni($classname);
        $code = ['$client->render()->furni(\''.$classname.'\')'];
        if ($v['icon']) {
            $r = $r->icon();
            $code[] = '->icon()';
        } else {
            if ($v['size'] !== null) {
                $r = $r->size($v['size']);
                $code[] = '->size('.$v['size'].')';
            }
            if ($v['dir'] !== null) {
                $r = $r->direction($v['dir']);
                $code[] = '->direction('.$v['dir'].')';
            }
            if ($v['state'] !== null) {
                $r = $r->state($v['state']);
                $code[] = '->state('.$v['state'].')';
            }
            if (! $v['shadow']) {
                $r = $r->shadow(false);
                $code[] = '->shadow(false)';
            }
        }
        $still = $r->url();
        if ($v['animated']) {
            $r = $r->format(RenderFormat::Gif);
            $code[] = '->format(RenderFormat::Gif)';
        }
        $code[] = '->url();';
        $tiles[] = ['label' => $v['label'], 'url' => $r->url(), 'still' => $v['animated'] ? $still : null, 'code' => studio_code($code), 'animated' => $v['animated']];
    }

    return ['tiles' => $tiles, 'total' => count($variants), 'shown' => count($tiles), 'error' => null];
}

/**
 * The grid as markup: a lazy picture, its label and its SDK code with a copy button (the button is
 * shown by the page's script; without it the code is still there to select).
 *
 * @param array{tiles: list<array{label: string, url: string, still: ?string, code: string, animated: bool}>, total: int, shown: int, error: ?string} $grid
 */
function studio_furni_grid_html(array $grid, string $classname): string
{
    if ($grid['error'] !== null) {
        return '<p class="avail avail--not-covered" role="status">'.e($grid['error']).'</p>';
    }
    $out = '<p class="note" role="status">Showing '.$grid['shown'].' of '.$grid['total'].' variants'
        .($grid['shown'] < $grid['total'] ? '; the custom panel below draws any other.' : '.').'</p><ul class="tiles">';
    foreach ($grid['tiles'] as $tile) {
        $out .= studio_tile_html($tile, $classname.', '.$tile['label']);
    }

    return $out.'</ul>';
}

/**
 * One tile: a lazy picture (an animation gives way to its still for reduced motion), a label, the SDK
 * code that builds exactly this address, and a copy button the page's script reveals.
 *
 * @param array{label: string, url: string, still: ?string, code: string, animated: bool, href?: string, current?: bool} $tile
 */
function studio_tile_html(array $tile, string $alt): string
{
    $img = '<img src="'.e($tile['url']).'" alt="'.e($alt).'" loading="lazy" decoding="async" data-fallback>';
    $picture = $tile['still'] !== null
        ? '<picture><source media="(prefers-reduced-motion: reduce)" srcset="'.e($tile['still']).'">'.$img.'</picture>'
        : $img;
    $label = e($tile['label']);
    if (isset($tile['href'])) {
        $label = '<a href="'.e($tile['href']).'"'.(($tile['current'] ?? false) ? ' aria-current="true"' : '').'>'.$label.'</a>';
    }

    return '<li class="tile'.(($tile['current'] ?? false) ? ' tile--current' : '').'"><figure class="tile__art">'.$picture.'</figure>'
        .'<p class="tile__label">'.$label.($tile['animated'] ? ' <span class="tag">gif</span>' : '').'</p>'
        .'<details class="tile__code"><summary>SDK</summary><pre><code>'.e($tile['code']).'</code></pre></details>'
        .'<button class="button button--small" type="button" data-copy hidden>Copy code</button></li>';
}

/** Figures to start from: ordinary, neutral looks (no real Habbo's), each a plain figure string. */
const STUDIO_FIGURES = [
    'sunny' => ['Sunny', STUDIO_FIGURE],
    'classic' => ['Classic', 'hr-115-42.hd-190-1.ch-215-62.lg-280-110.sh-305-62'],
    'hoodie' => ['Hoodie', 'hr-155-37.hd-180-10.ch-255-66.lg-275-64.sh-295-62'],
    'long-hair' => ['Long hair', 'hr-890-45.hd-600-1.ch-665-92.lg-715-82.sh-725-92'],
    'silver' => ['Silver', 'hr-545-1408.hd-600-8.ch-3030-82.lg-3023-110.sh-3016-64'],
    'spiky' => ['Spiky', 'hr-831-61.hd-629-2.ch-635-70.lg-716-66.sh-735-92'],
];
/** Effects offered as chips; the effect field takes any id or name. */
const STUDIO_EFFECT_CHIPS = ['dance.1' => 'Dance 1', 'dance.2' => 'Dance 2', 'dance.3' => 'Dance 3', 'dance.4' => 'Dance 4'];
/** The options a chip or a wheel button may set, and nothing else. */
const STUDIO_AVATAR_PICKS = ['dir', 'head', 'gesture', 'action', 'effect', 'headonly', 'preset'];

/**
 * A chip or wheel button sends `pick=field:value`; this applies it to the options and drops `pick`, so
 * the page can redirect to an address that holds only the state. A value is not judged here: the
 * avatar builder says in words what it refuses. An empty value clears the option.
 *
 * @param array<string, mixed> $in
 *
 * @return array<string, string>
 */
function studio_avatar_pick(array $in): array
{
    $out = [];
    foreach ($in as $name => $value) {
        $default = ($name === 'scale' && $value === '1') || ($name === 'anim' && $value === 'webp');
        if ($name !== 'pick' && is_string($value) && $value !== '' && ! $default) {
            $out[$name] = $value;
        }
    }
    $pick = is_string($in['pick'] ?? null) ? $in['pick'] : '';
    if (preg_match('~^([a-z]{3,8}):([\w.\-]{0,40})$~', $pick, $m) !== 1 || ! in_array($m[1], STUDIO_AVATAR_PICKS, true)) {
        return $out;
    }
    if ($m[1] === 'preset') {
        if (isset(STUDIO_FIGURES[$m[2]])) {
            $out['figure'] = STUDIO_FIGURES[$m[2]][1];
        }

        return $out;
    }
    if ($m[2] === '') {
        unset($out[$m[1]]);
    } else {
        $out[$m[1]] = $m[2];
    }

    return $out;
}

/**
 * The eight directions as a wheel: north at the top, then clockwise. A button sends its own pick.
 *
 * @param array<string, mixed> $in
 */
function studio_direction_wheel(array $in, string $field, string $label): string
{
    $current = is_string($in[$field] ?? null) ? $in[$field] : '';
    $arrows = [7 => '↖', 0 => '↑', 1 => '↗', 6 => '←', 2 => '→', 5 => '↙', 4 => '↓', 3 => '↘'];
    $cells = '';
    foreach ([7, 0, 1, 6, null, 2, 5, 4, 3] as $d) {
        $cells .= $d === null
            ? '<span class="wheel__hub" aria-hidden="true">'.e($field === 'dir' ? 'body' : 'head').'</span>'
            : '<button class="wheel__btn" type="submit" name="pick" value="'.e($field.':'.$d).'" aria-label="'.e($label.' '.$d).'" aria-pressed="'.($current === (string) $d ? 'true' : 'false').'">'.$arrows[$d].'</button>';
    }

    return '<fieldset class="wheel"><legend>'.e($label).'</legend><div class="wheel__grid">'.$cells.'</div>'
        .'<button class="chip chip--btn" type="submit" name="pick" value="'.e($field.':').'" aria-pressed="'.($current === '' ? 'true' : 'false').'">Default</button></fieldset>';
}

/**
 * A row of chips for one option. A chip sets the option; the chip that is on clears it.
 *
 * @param array<string, mixed> $in
 * @param array<array-key, string> $choices value => label
 */
function studio_chip_group(array $in, string $field, string $label, array $choices): string
{
    $current = is_string($in[$field] ?? null) ? $in[$field] : '';
    $out = '<fieldset class="chipset"><legend>'.e($label).'</legend><div class="chips">';
    foreach ($choices as $value => $text) {
        $on = $current === (string) $value;
        $out .= '<button class="chip chip--btn" type="submit" name="pick" value="'.e($field.':'.($on ? '' : $value)).'" aria-pressed="'.($on ? 'true' : 'false').'">'.e($text).'</button>';
    }

    return $out.'</div></fieldset>';
}

/**
 * The avatar's look from a figure and the options, for the preset thumbnails and the direction strip.
 *
 * @param array<string, mixed> $in
 *
 * @return list<array{label: string, url: string, still: ?string, code: string, animated: bool, href: string, current: bool}>
 */
function studio_avatar_strip(array $in, string $base, string $page): array
{
    $tiles = [];
    $current = is_string($in['dir'] ?? null) ? $in['dir'] : '';
    foreach (range(0, 7) as $d) {
        $studio = studio_avatar(['dir' => (string) $d] + $in, $base);
        if ($studio['url'] === null) {
            return [];
        }
        $query = array_filter(['dir' => (string) $d] + $in, static fn(mixed $v): bool => is_string($v) && $v !== '');
        $tiles[] = ['label' => 'Direction '.$d, 'url' => $studio['url'], 'still' => $studio['still'] !== $studio['url'] ? $studio['still'] : null, 'code' => $studio['code'], 'animated' => $studio['animated'], 'href' => $page.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986), 'current' => $current === (string) $d];
    }

    return $tiles;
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
    return site_config()['image_source'] === 'render' ? null : 'The studio draws with the render routes, so it needs the pictures set to “render” (config `images`).';
}

// ---- rooms ----------------------------------------------------------------------------------------

/** Room presets: a plan (rows of tile heights, x = no tile), the door, the decor and the items. */
const STUDIO_ROOMS = [
    // The door is a tile on the room's edge: here the leftmost column of row 3, which the plan opens.
    'lounge' => [
        'label' => 'A modern lounge',
        'plan' => "xxxxxxxxxx\nx00000000x\nx00000000x\n000000000x\nx00000000x\nx00000000x\nx00000000x\nxxxxxxxxxx",
        'door' => '0,3',
        'floor' => '110',
        'wall' => '110',
        'land' => '6.8',
        'items' => "mafia_c26_sofa_white 2 1 4\nmafia_c26_coffeetable_white 3 3 0\nmafia_c26_planter_white 8 1 4\nwindow_basic :w=6,0 l=10,75 r\nwindow_basic :w=0,5 l=10,75 l",
    ],
    'cottage' => [
        'label' => 'A garden cottage',
        'plan' => "xxxxxxxxxx\nx00000000x\nx00000000x\n000000000x\nx00000000x\nx00000000x\nx00000000x\nxxxxxxxxxx",
        'door' => '0,3',
        'floor' => '106',
        'wall' => '105',
        'land' => '3.4',
        'items' => "ducket_c25_rug 4 3 0\nducket_c26_cottageplant 8 1 4\nducket_c26_plantpot 1 6 2\nwindow_basic :w=5,0 l=10,75 r\nwindow_basic :w=0,5 l=10,75 l",
    ],
    'studio' => [
        'label' => 'A bright studio',
        'plan' => "xxxxxxxx\nx000000x\nx000000x\n0000000x\nx000000x\nx000000x\nxxxxxxxx",
        'door' => '0,3',
        'floor' => '107',
        'wall' => '108',
        'land' => '3.5',
        'items' => "throne 2 2 2\nthrone 2 4 2\nmafia_c26_planter_white 6 1 4\nwindow_basic :w=4,0 l=10,75 r",
    ],
    'empty' => [
        'label' => 'An empty room',
        'plan' => "xxxxxx\nx0000x\n00000x\nx0000x\nxxxxxx",
        'door' => '0,2',
        'floor' => '109',
        'wall' => '109',
        'land' => '',
        'items' => '',
    ],
];
/**
 * The landscapes the render route knows, as sky.scene ids a room accepts, each scene with the
 * sky the content pairs it with. A landscape shows through the windows on a wall. Empty when the
 * catalogue can't be had right now: the field is then a plain text box.
 *
 * @return array<string, string> id => label
 */
function studio_landscape_choices(?Client $client = null): array
{
    /** @var array<string, string>|null $memo */
    static $memo = null;
    if ($client === null && $memo !== null) {
        return $memo;
    }
    try {
        $decor = ($client ?? furni_client())->roomDecor()->get();
    } catch (FurniException) {
        return [];
    }
    $choices = ['' => 'None', '0.0' => 'Default sky'];
    foreach ($decor->landscape->scenes as $scene) {
        $choices[$scene->defaultSky.'.'.$scene->id] = $scene->label;
    }
    if ($client === null) {
        $memo = $choices;
    }

    return $choices;
}

/** The two lines that turn a spec into a picture, shown under the spec's code. */
const STUDIO_ROOM_CODE_TAIL = "\$url = \$client->render()->room(\$spec)->url();      // small rooms: GET ?spec=\n\$image = \$client->render()->fetch(\$client->render()->postedRoom(\$spec));   // any size: POST, nothing stored";
/** Furni the editor offers to place: a coherent few, each a plain classname. */
const STUDIO_ROOM_PALETTE = [
    'mafia_c26_sofa_white' => 'Sofa',
    'mafia_c26_coffeetable_white' => 'Table',
    'mafia_c26_planter_white' => 'Planter',
    'throne' => 'Throne',
    'ducket_c25_rug' => 'Rug',
    'ducket_c26_cottageplant' => 'Plant',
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
            $value = trim($field($name, $preset[$name]));
            if ($value !== '') {
                if ($name === 'land' ? preg_match('~^\d{1,2}\.\d{1,2}$~', $value) !== 1 : preg_match('~^[0-9.]{1,10}$~', $value) !== 1) {
                    throw new InvalidArgumentException($name === 'land' ? 'A landscape is a sky and a scene, as sky.scene: for example 3.4 (or 0.0, the default).' : 'A floor or wallpaper is an official id, such as 111.');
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
            if (preg_match('~^([\w.*\-]{1,100})\s+(:w=\d{1,2},\d{1,2} [lr]=\d{1,3},\d{1,3} [lr])(?:\s+([\w\-]{1,30}))?$~', $line, $w) === 1) {
                $wallState = $w[3] ?? null;
                $spec = $spec->withWallItem(new WallItem($w[1], $w[2], state: $wallState));
                $code[] = '->withWallItem(new WallItem(\''.$w[1].'\', \''.$w[2].'\''.($wallState !== null ? ', state: \''.$wallState.'\'' : '').'))';

                continue;
            }
            if (preg_match('~^([\w.*\-]{1,100})\s+(\d{1,2})\s+(\d{1,2})(?:\s+(\d))?(?:\s+([\w\-]{1,30}))?$~', $line, $m) !== 1) {
                throw new InvalidArgumentException('An item line is: classname x y [direction] [state], for example “throne 3 2 2 active”, or a wall item: classname :w=2,3 l=10,40 l [state].');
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

/** Whether the page can offer the editor: it draws with the live render route, so not in sample mode. */
function studio_room_editor_enabled(): bool
{
    return ! is_fixture_mode() && site_config()['image_source'] === 'render';
}

/**
 * The editor's markup: the picture, the canvas laid over it, the furni to add and the controls. The
 * script in room-editor.js takes it from here; without the script it is a picture and a note.
 *
 * @param array<string, mixed> $in
 */
function studio_room_editor_html(array $in): string
{
    $palette = '';
    foreach (STUDIO_ROOM_PALETTE as $cn => $label) {
        $palette .= '<button class="chip chip--btn" type="button" data-add="'.e($cn).'" hidden>+ '.e($label).'</button>';
    }

    return '<section class="block room-editor" data-room-editor data-max-items="'.e((string) STUDIO_ROOM_MAX_ITEMS).'" aria-labelledby="editor">
  <h2 class="section-title" id="editor"><span>Editor</span> Move things in the picture</h2>
  <div class="room-editor__bar">
    <div class="room-editor__palette" data-room-palette role="group" aria-label="Add furni">
      '.$palette.'
    </div>
    <div class="room-editor__acts">
      <button class="button button--small" type="button" data-act="undo" disabled>Undo</button>
      <button class="button button--small" type="button" data-act="redo" disabled>Redo</button>
    </div>
  </div>
  <div class="room-editor__stage">
    <img data-room-img class="room-editor__img" src="'.e(url('/studio-room-image.php', studio_room_query($in))).'" alt="The room as drawn">
    <canvas data-room-overlay class="room-editor__overlay" aria-label="Room editor. Click an item, then use the arrow keys to move it, R to turn it, Delete to remove it."></canvas>
  </div>
  <p class="note" data-room-status role="status"></p>
  <p class="note">As in the game: <strong>Ctrl-click</strong> picks an item up, <strong>Shift-click</strong> turns it, <strong>Alt-drag</strong> (or just drag) moves it, <strong>double-click</strong> steps its state. Arrow keys nudge, <kbd>R</kbd> turns, <kbd>Delete</kbd> removes, <kbd>Ctrl</kbd>+<kbd>Z</kbd> undoes. Wall items are edited in the Items box below. Every change rewrites the spec, its PHP and its JSON.</p>
</section>';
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
function studio_room_fetch(Client $client, RoomSpec $spec, int $scale = 1): RenderImage
{
    $render = $client->render();
    $posted = $render->postedRoom($spec);

    return $render->fetch($scale > 1 ? $posted->scale($scale) : $posted);
}

/**
 * The picture's size for the editor: 1 or 2 (the editor draws at 2 so the tiles are big enough to aim at).
 *
 * @param array<string, mixed> $in
 */
function studio_room_scale(array $in): int
{
    return studio_int($in, 'scale', 1, 2, 'The room size') ?? 1;
}

/**
 * What the room editor needs to know about one furni: its footprint, the directions and states it has
 * and a still picture per direction (for the ghost while dragging). A fixed shape, named fields only,
 * for a classname that passed the same check as the furni grid: one cached call per item, no body of the
 * API is passed on. Null when the item is unknown or has no footprint on record.
 *
 * @return array{cn: string, w: int, l: int, z: float, stack: bool, dirs: list<int>, states: int, still: array<array-key, string>}|null
 */
function studio_room_furni_meta(Client $client, string $classname, string $base): ?array
{
    if (! studio_grid_classname($classname)) {
        return null;
    }
    try {
        $item = $client->furni()->item($classname)->find();
    } catch (FurniException) {
        return null;
    }
    $facts = $item?->detail->facts;
    if ($facts === null) {
        return null;
    }
    $dirs = $facts->directions !== null && $facts->directions !== [] ? array_values($facts->directions) : [2];
    $visual = null;
    try {
        $visual = $client->furni()->item($classname)->visual()->get()->visual;
    } catch (FurniException) {
    }
    $still = [];
    foreach ($dirs as $d) {
        $still[(string) $d] = Render::at($base)->furni($classname)->scale(2)->direction($d)->url();
    }

    return ['cn' => $classname, 'w' => max(1, $facts->dimensions->x), 'l' => max(1, $facts->dimensions->y), 'z' => (float) $facts->dimensions->z, 'stack' => $facts->behaviours->stack === true, 'dirs' => $dirs, 'states' => max(1, count($visual->states ?? [])), 'still' => $still];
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
