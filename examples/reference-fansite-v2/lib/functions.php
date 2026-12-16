<?php

declare(strict_types=1);

/*
 * The site's shared helpers: configuration, the SDK client, the visitor's hotel, input, links and
 * failure wording. Plain functions; every page calls the ones it needs.
 */

use Furni\Cache\Cache;
use Furni\Client;
use Furni\Exceptions\BadRequestException;
use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\ForbiddenException;
use Furni\Exceptions\FurniException;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\PrivateProfileException;
use Furni\Exceptions\QuotaExceededException;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\UnauthorizedException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\GuzzleTransport;
use Furni\KeyExposure;
use Furni\Profile;
use FurniClubV2\Dev\DispatchBudget;
use FurniClubV2\Dev\RequestLog;
use FurniClubV2\Erasure\ErasureStore;
use FurniClubV2\Erasure\Purge;
use FurniClubV2\Fixtures\FeedScenarios;
use FurniClubV2\Fixtures\FixtureApi;

const SITE_ROOT = __DIR__.'/..';
const APP_NAME = 'FurniClub/2.0';
/**
 * The scrape guard's numbers for a public deployment (the production profile): a little tighter than the
 * development defaults, and the day's budget kept well inside an app's pool. Anything set under
 * `guard` in config.local.php wins over these.
 */
const SITE_PRODUCTION_GUARD = [
    'page_capacity' => 40,
    'page_refill' => 0.5,
    'spend_capacity' => 25,
    'spend_refill' => 0.25,
    'deep_capacity' => 10,
    'deep_refill' => 1 / 60,
    'write_capacity' => 3,
    'write_refill' => 1 / 600,
    'daily_budget' => 3000,
    'request_cap' => 12,
    'proxy_capacity' => 300,
    'proxy_refill' => 20,
];

// ---- configuration and the SDK client ---------------------------------------------------------

/**
 * The site's settings from config.local.php, with credentials resolved. Credentials come from
 * `api.key`/`api.headers`, then the environment (FURNI_API_KEY, FURNI_API_BASE_URL,
 * FURNI_API_HEADERS), then the dotenv file named by `api.env_file`. Never print this array.
 *
 * @return array{mode: string, profile: 'development'|'production', var_dir: string, key: ?string, base_url: string, headers: array<string, string>, hotel: string, images: bool, image_source: 'off'|'render', render_base: string, featured_bundle: ?string, dev_timing: bool, dispatch_cap: ?int, retries: bool, request_log: bool, feed_token: ?string, feed_dir: string, publishable_key: ?string, studio_save: bool, umami_website_id: ?string, render_proxy: bool, erasure_dir: string, guard: array{enabled: bool, dir: string, limits: array<array-key, mixed>, proxy_header: ?string}, problems: list<string>}
 */
function site_config(): array
{
    /** @var array{mode: string, profile: 'development'|'production', var_dir: string, key: ?string, base_url: string, headers: array<string, string>, hotel: string, images: bool, image_source: 'off'|'render', render_base: string, featured_bundle: ?string, dev_timing: bool, dispatch_cap: ?int, retries: bool, request_log: bool, feed_token: ?string, feed_dir: string, publishable_key: ?string, studio_save: bool, umami_website_id: ?string, render_proxy: bool, erasure_dir: string, guard: array{enabled: bool, dir: string, limits: array<array-key, mixed>, proxy_header: ?string}, problems: list<string>}|null $config */
    static $config = null;
    if ($config !== null) {
        return $config;
    }
    // FURNI_CLUB_CONFIG may name another file (the tests use it); by default, config.local.php.
    $file = getenv('FURNI_CLUB_CONFIG') ?: SITE_ROOT.'/config.local.php';
    $local = is_file($file) ? require $file : [];
    $config = site_config_from(is_array($local) ? $local : [], getenv());

    return $config;
}

/**
 * @param array<mixed>          $local       the config.local.php array
 * @param array<string, string> $environment the process environment
 *
 * @return array{mode: string, profile: 'development'|'production', var_dir: string, key: ?string, base_url: string, headers: array<string, string>, hotel: string, images: bool, image_source: 'off'|'render', render_base: string, featured_bundle: ?string, dev_timing: bool, dispatch_cap: ?int, retries: bool, request_log: bool, feed_token: ?string, feed_dir: string, publishable_key: ?string, studio_save: bool, umami_website_id: ?string, render_proxy: bool, erasure_dir: string, guard: array{enabled: bool, dir: string, limits: array<array-key, mixed>, proxy_header: ?string}, problems: list<string>}
 */
function site_config_from(array $local, array $environment): array
{
    $api = is_array($local['api'] ?? null) ? $local['api'] : [];
    $dotenv = is_string($api['env_file'] ?? null) ? read_env_file($api['env_file']) : [];
    $setting = static function (mixed $explicit, string $name) use ($environment, $dotenv): ?string {
        foreach ([$explicit, $environment[$name] ?? null, $dotenv[$name] ?? null] as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    };

    $problems = [];
    $mode = $local['mode'] ?? 'fixture';
    if ($mode !== 'fixture' && $mode !== 'live') {
        $problems[] = 'mode must be "fixture" or "live".';
        $mode = 'live';   // never fall back to sample data silently
    }

    $headers = [];
    if (is_array($api['headers'] ?? null) && $api['headers'] !== []) {
        $rawHeaders = $api['headers'];
    } else {
        $json = $setting(null, 'FURNI_API_HEADERS');
        $rawHeaders = $json === null ? [] : json_decode($json, true);
    }
    if (! is_array($rawHeaders)) {
        $problems[] = 'FURNI_API_HEADERS must be a JSON object of header => value (its contents are not shown).';
        $rawHeaders = [];
    }
    foreach ($rawHeaders as $name => $value) {
        if (is_string($name) && is_string($value) && $value !== '') {
            $headers[$name] = $value;
        } else {
            $problems[] = 'Every extra API header needs a non-empty value (values are not shown).';
        }
    }

    $key = $setting($api['key'] ?? null, 'FURNI_API_KEY');
    $baseUrl = $setting($api['base_url'] ?? null, 'FURNI_API_BASE_URL') ?? \Furni\Config::DEFAULT_BASE_URL;
    if ($mode === 'live' && $key === null) {
        $problems[] = 'Live mode needs an API key (api.key, FURNI_API_KEY or api.env_file).';
    }
    // https always; plain http only to this machine (a stub API in a test), where no key crosses a network.
    $loopback = parse_url($baseUrl, PHP_URL_SCHEME) === 'http' && in_array(parse_url($baseUrl, PHP_URL_HOST), ['127.0.0.1', 'localhost', '[::1]'], true);
    if ($mode === 'live' && parse_url($baseUrl, PHP_URL_SCHEME) !== 'https' && ! $loopback) {
        $problems[] = 'The API base URL must use https.';
    }

    // The production profile (config.example.php): what a public deployment may and may not do. Anything a
    // development setting asks for that it refuses is a problem, so a live page shows the setup error
    // page rather than quietly running a dev control in public. An unknown profile is read as production.
    $profile = $local['profile'] ?? 'development';
    if ($profile !== 'development' && $profile !== 'production') {
        $problems[] = 'profile must be "development" or "production".';
        $profile = 'production';
    }
    $dev = is_array($local['dev'] ?? null) ? $local['dev'] : [];
    $guard = is_array($local['guard'] ?? null) ? $local['guard'] : [];
    $renderProxy = $mode === 'live' && ($local['render_proxy'] ?? false) === true;
    $requestLog = ($dev['request_log'] ?? false) === true;
    $devTiming = ($dev['timing'] ?? false) === true;
    $dispatchCap = is_int($dev['dispatch_cap'] ?? null) ? $dev['dispatch_cap'] : null;
    if ($profile === 'production') {
        foreach ([
            'render_proxy' => $renderProxy,
            'dev.request_log' => $requestLog,
            'dev.timing' => $devTiming,
            'dev.dispatch_cap' => $dispatchCap !== null,
            'api.headers (Access headers)' => $headers !== [],
        ] as $name => $asked) {
            if ($asked) {
                $problems[] = 'The production profile does not allow '.$name.'.';
            }
        }
        if ($mode !== 'live') {
            $problems[] = 'The production profile runs live.';
        }
        if (rtrim($baseUrl, '/') !== \Furni\Config::DEFAULT_BASE_URL) {
            $problems[] = 'The production profile talks to the public API at '.\Furni\Config::DEFAULT_BASE_URL.' only.';
        }
        if (($guard['enabled'] ?? true) !== true) {
            $problems[] = 'The production profile keeps the scrape guard on.';
        }
        // Whatever was asked for, the dev controls are off.
        $renderProxy = false;
        $requestLog = false;
        $devTiming = false;
        $dispatchCap = null;
        $headers = [];
        $guard += SITE_PRODUCTION_GUARD;
    }
    // Where the site writes (its cache, guard state, logs, feed and erasure records): var/ beside the code
    // unless set (api: var_dir, or FURNI_CLUB_VAR_DIR). Absolute, and writable by the PHP user.
    $varDir = $setting($local['var_dir'] ?? null, 'FURNI_CLUB_VAR_DIR') ?? SITE_ROOT.'/var';
    if ($varDir[0] !== '/' && preg_match('~^[A-Za-z]:[\\\\/]~', $varDir) !== 1) {
        $problems[] = 'var_dir must be an absolute path.';
        $varDir = SITE_ROOT.'/var';
    }
    $varDir = rtrim($varDir, '/\\');

    // 'render' (the default): the SDK's render() builders; 'off'. 'furni-v0' (the retired experimental renderer's
    // old name) and true now mean 'render'. Anything else is off, never a guess.
    // Cookie-free Umami analytics, off unless a website id is set (analytics.umami_website_id or
    // FURNI_UMAMI_WEBSITE_ID). The id is the operator's own, so it is never in the repository, and a value
    // that is not a UUID is not used at all rather than printed into a page.
    $umamiId = $setting(is_array($local['analytics'] ?? null) ? ($local['analytics']['umami_website_id'] ?? null) : null, 'FURNI_UMAMI_WEBSITE_ID');
    if ($umamiId !== null && preg_match('~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~iD', $umamiId) !== 1) {
        $umamiId = null;
    }

    $imageSource = match ($local['images'] ?? 'render') {
        'render', 'furni-v0', true => 'render',
        default => 'off',
    };
    $renderBase = match (true) {
        $mode === 'fixture' => '/render-sample.php',
        $renderProxy => '/render-proxy.php',
        default => $baseUrl,
    };
    $hotel = is_string($local['hotel'] ?? null) ? strtolower($local['hotel']) : 'nl';
    $featured = is_string($local['featured_bundle'] ?? null) ? $local['featured_bundle'] : null;
    // The scrape guard (docs/SCRAPE-GUARD.md): on in live mode; in fixture mode only when asked for (the tests do).
    $guardDir = is_string($guard['dir'] ?? null) && $guard['dir'] !== '' ? $guard['dir'] : $varDir.'/guard';
    $guardOn = is_bool($guard['enabled'] ?? null) ? $guard['enabled'] : $mode === 'live';

    return [
        'mode' => $mode,
        'profile' => $profile,
        'var_dir' => $varDir,
        'key' => $key,
        'base_url' => $baseUrl,
        'headers' => $headers,
        'hotel' => Hotel::tryFrom($hotel) !== null && $hotel !== '' ? $hotel : 'nl',
        'images' => $imageSource !== 'off',
        'image_source' => $imageSource,
        // Where <img> URLs for renders point: the API itself in production, this site's sample route in
        // sample mode, or (for testing behind Cloudflare Access) this site's image proxy.
        'render_base' => $renderBase,
        'featured_bundle' => $featured ?? ($mode === 'fixture' ? 'sample_picnic_room' : null),
        'dev_timing' => $devTiming,
        'dispatch_cap' => $dispatchCap,
        'retries' => ($dev['retries'] ?? true) !== false,
        'request_log' => $requestLog,
        // The feed token is attribution, kept like the key: only from the environment or the dotenv file.
        'feed_token' => $setting(null, 'FURNI_FEED_TOKEN'),
        // A publishable key may be shown to a browser, but it too comes only from the environment or the dotenv file.
        'publishable_key' => $setting(null, 'FURNI_PUBLISHABLE_KEY'),
        // Saving studio rooms spends the app's stored-room quota with its secret key, so it is the operator's switch.
        'studio_save' => $setting(null, 'FURNI_STUDIO_SAVE') === '1',
        'umami_website_id' => $umamiId,
        // What the site remembers to honour erasures (ids only): see src/Erasure.
        'erasure_dir' => is_string($local['erasure_dir'] ?? null) && $local['erasure_dir'] !== '' ? $local['erasure_dir'] : $varDir.'/erasures',
        // The image proxy, for testing behind Cloudflare Access only: see public/render-proxy.php.
        'render_proxy' => $renderProxy,
        'feed_dir' => is_string($local['feed_dir'] ?? null) && $local['feed_dir'] !== '' ? $local['feed_dir'] : $varDir.'/feed',
        'guard' => [
            'enabled' => $guardOn,
            'dir' => $guardDir,
            'limits' => $guard,
            'proxy_header' => is_string($guard['proxy_header'] ?? null) && preg_match('~^[A-Za-z][A-Za-z0-9\-]{0,40}$~', $guard['proxy_header']) === 1 ? $guard['proxy_header'] : null,
        ],
        'problems' => $problems,
    ];
}

/**
 * The one SDK client for this request.
 *
 * - Live: the real API, with a file cache in var/cache (outside public/), so fresh answers are
 *   reused across page views and cost nothing.
 * - Fixture: the same SDK on an in-process sample API (never the network). A live failure is never
 *   answered from fixtures.
 */
function furni_client(): Client
{
    /** @var Client|null $client */
    static $client = null;
    $override = furni_client_override();
    if ($override !== null) {
        return $override;
    }
    if ($client !== null) {
        return $client;
    }
    $config = site_config();

    if ($config['mode'] === 'fixture') {
        $client = Furni::client('fixture-mode', appName: APP_NAME, transport: guard_transport(FixtureApi::transport(SITE_ROOT.'/fixtures/dataset.json', rtrim($config['feed_dir'], '/').'/composed-rooms.json')), erasedSubjects: erasure_store()->guard());

        return $client;
    }
    if ($config['problems'] !== [] || $config['key'] === null) {
        throw new ConfigurationException('Live mode is not configured: '.implode(' ', $config['problems']));
    }

    // Development-only measurement settings (config.local.php "dev"): a hard cap on real dispatches
    // across requests, and the retries switched off, so a measurement plan cannot overspend; or, with
    // no cap, a log of what each page view cost (var/measure/requests.log).
    $transport = $config['dispatch_cap'] === null ? null : new DispatchBudget(new GuzzleTransport(5.0, 20.0), $config['dispatch_cap'], $config['var_dir'].'/measure/dispatches.log');
    // The scrape guard reserves every call that leaves the process: see lib/guard.php.
    if ($config['guard']['enabled']) {
        $transport = guard_transport($transport ?? new GuzzleTransport(5.0, 20.0));
    }
    $profile = $config['retries'] ? null : Profile::interactive()->with(name: 'no-retries', transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);

    $client = Furni::client(
        $config['key'],
        baseUrl: $config['base_url'],
        appName: APP_NAME,
        headers: $config['headers'],
        transport: $transport,
        profile: $profile,
        cache: Cache::files($config['var_dir'].'/cache'),
        logger: $config['request_log'] ? new RequestLog($config['var_dir'].'/measure/requests.log', page_path()) : null,
        feedToken: $config['feed_token'],
        erasedSubjects: erasure_store()->guard(),
    );

    return $client;
}

/**
 * The client the image proxy fetches pictures with: the same host and headers, but no key spent (the
 * fetch is keyless) and no scrape-guard reservation, so a page of thumbnails never uses the API's
 * budget. The proxy has its own per-visitor bucket instead (Guard::admitProxy). Fixture mode has no proxy.
 */
function furni_render_client(): Client
{
    /** @var Client|null $client */
    static $client = null;
    $override = furni_client_override();
    $config = site_config();
    if ($override !== null || $config['mode'] === 'fixture' || $config['problems'] !== [] || $config['key'] === null) {
        return furni_client();
    }
    if ($client !== null) {
        return $client;
    }
    $transport = $config['dispatch_cap'] === null ? null : new DispatchBudget(new GuzzleTransport(5.0, 20.0), $config['dispatch_cap'], $config['var_dir'].'/measure/dispatches.log');
    $client = Furni::client($config['key'], baseUrl: $config['base_url'], appName: APP_NAME, headers: $config['headers'], transport: $transport);

    return $client;
}

/**
 * The client the live market page follows feeds with. Live: the site's client, which carries the
 * feed token. Fixture: a client over the SDK's scripted feed server and a fixed clock, so no
 * request leaves the process and no sleep happens; every other page keeps the real clock.
 */
function feed_client(Hotel $hotel): Client
{
    return is_fixture_mode() ? FeedScenarios::client($hotel) : furni_client();
}

/**
 * What the embed page may do with the configured key: only a publishable (`pk_`) key is ever put in
 * a page. A secret key, a feed token or anything else is refused, and its value is never returned.
 *
 * @return array{state: 'none'|'ok'|'not-publishable', key: ?string}
 */
function embed_key_decision(?string $value): array
{
    if ($value === null || $value === '') {
        return ['state' => 'none', 'key' => null];
    }

    return KeyExposure::fromKey($value) === KeyExposure::Publishable
        ? ['state' => 'ok', 'key' => $value]
        : ['state' => 'not-publishable', 'key' => null];
}

/** What this site records about erasures: the erased Habbos' ids, the sync cursor, the last run. */
function erasure_store(): ErasureStore
{
    return new ErasureStore(site_config()['erasure_dir']);
}

/** What the site deletes for an erased Habbo: its cached API answers and the log lines that name them. */
function erasure_purge(): Purge
{
    $var = site_config()['var_dir'];

    return new Purge($var.'/cache', [$var.'/log/*.log', $var.'/measure/dispatches*details*']);
}

/**
 * A 404 for a Habbo this site has kept something about is an erasure (or a Habbo that never existed): the
 * terms say to treat it the same way. Anything cached that names the id is deleted, and if there was
 * anything, the Habbo is recorded as erased. An id nothing was kept for is not recorded: a made-up id in an
 * address can't grow the list.
 */
function erasure_note_not_found(Hotel $hotel, ?string $habboId, ?ErasureStore $store = null, ?Purge $purge = null): void
{
    if ($habboId === null || preg_match('~^[A-Za-z0-9]+-[A-Za-z0-9_\-]{6,100}$~', $habboId) !== 1) {
        return;
    }
    $removed = ($purge ?? erasure_purge())->forId($habboId);
    if ($removed['cache'] > 0 || $removed['log'] > 0) {
        ($store ?? erasure_store())->add($hotel, $habboId);
    }
}

/** The page's path without its query string (which can hold a Habbo's name), for the request log. */
function page_path(): string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? null;

    return is_string($script) && $script !== '' ? $script : 'cli';
}

/** For tests only: answer furni_client() with this client instead. */
function furni_client_override(?Client $client = null, bool $set = false): ?Client
{
    /** @var Client|null $override */
    static $override = null;
    if ($set) {
        $override = $client;
    }

    return $override;
}

function is_fixture_mode(): bool
{
    return site_config()['mode'] === 'fixture';
}

/**
 * Reads KEY=value lines from a dotenv file (such as the SDK repository's .env) without touching
 * the process environment. Supports comments, `export`, and quoted values.
 *
 * @return array<string, string>
 */
function read_env_file(string $path): array
{
    if (! is_file($path)) {
        return [];
    }
    $values = [];
    foreach (preg_split('/\R/', (string) file_get_contents($path)) ?: [] as $line) {
        if (! preg_match('/^\s*(?:export\s+)?([A-Za-z_]\w*)\s*=\s*(.*?)\s*$/', $line, $m) || str_starts_with(trim($line), '#')) {
            continue;
        }
        $value = $m[2];
        $quote = $value[0] ?? '';
        if (($quote === '"' || $quote === "'") && strlen($value) >= 2 && str_ends_with($value, $quote)) {
            $value = substr($value, 1, -1);
        } else {
            $value = trim((string) preg_replace('/\s+#.*$/', '', $value));
        }
        $values[$m[1]] = $value;
    }

    return $values;
}

// ---- input, hotel and links -------------------------------------------------------------------

/** A trimmed query-string value, at most $max characters, or null when absent or blank. */
function input(string $name, int $max = 80): ?string
{
    $value = $_GET[$name] ?? null;
    if (! is_string($value) || trim($value) === '') {
        return null;
    }

    return mb_substr(trim($value), 0, $max);
}

/** The visitor's hotel (?hotel=de), or the configured default. */
function current_hotel(): Hotel
{
    $hotel = Hotel::tryFrom(strtolower(input('hotel', 3) ?? ''));
    if ($hotel === null || $hotel === Hotel::Unrecognized) {
        return Hotel::from(site_config()['hotel']);
    }

    return $hotel;
}

function hotel_name(Hotel $hotel): string
{
    return match ($hotel) {
        Hotel::COM => 'Habbo.com', Hotel::BR => 'Habbo.com.br', Hotel::TR => 'Habbo.com.tr',
        default => 'Habbo.'.$hotel->value,
    };
}

/**
 * A link to one of the site's pages, always carrying the visitor's hotel. Null values are left out.
 *
 * @param array<string, string|int|null> $query
 */
function url(string $page, array $query = [], ?Hotel $hotel = null): string
{
    $query = ['hotel' => ($hotel ?? current_hotel())->value] + $query;
    $query = array_filter($query, static fn(string|int|null $value): bool => $value !== null && $value !== '');

    return $page.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

// ---- failures ---------------------------------------------------------------------------------

/**
 * What went wrong, in words a visitor can act on. Missing, unavailable and misconfigured are kept
 * apart: a failed lookup is never presented as "nothing exists".
 *
 * @return array{kind: string, status: int, title: string, message: string}
 */
function describe_failure(Throwable|string $failure): array
{
    $class = is_string($failure) ? $failure : $failure::class;
    $is = static fn(string $parent): bool => is_a($class, $parent, true);

    return match (true) {
        // Before Forbidden: a private profile is a 403 too, but nothing is wrong with the site.
        $is(PrivateProfileException::class)
            => ['kind' => 'private', 'status' => 403, 'title' => 'This profile is private', 'message' => 'Habbo shows only this Habbo’s basic card, so Furni.info serves nothing more about them.'],
        $is(ConfigurationException::class), $is(MissingApiKeyException::class), $is(UnauthorizedException::class), $is(ForbiddenException::class)
            => ['kind' => 'setup', 'status' => 503, 'title' => 'This site isn’t connected to Furni.info', 'message' => 'Its server-side configuration needs attention. Nothing is wrong with what you were looking for.'],
        $is(NotFoundException::class)
            => ['kind' => 'missing', 'status' => 404, 'title' => 'Not found', 'message' => 'Furni.info has nothing by that name.'],
        $is(QuotaExceededException::class), $is(RateLimitExceededException::class)
            => ['kind' => 'busy', 'status' => 503, 'title' => 'One moment, please', 'message' => 'This site is asking Furni.info too much right now. Try again shortly.'],
        $is(DataUnavailableException::class)
            => ['kind' => 'no-data', 'status' => 503, 'title' => 'No data to show right now', 'message' => 'Furni.info answered, but has no data for this at the moment. That doesn’t mean it doesn’t exist.'],
        $is(BadRequestException::class)
            => ['kind' => 'bad-request', 'status' => 400, 'title' => 'That link doesn’t work', 'message' => 'It asks for a filter or page Furni.info doesn’t accept.'],
        // Furni.info did answer, but not in a shape the SDK can use (a required field missing, say).
        // Showing nothing beats showing something wrong; it isn't an outage, so it isn't called one.
        $is(UnexpectedResponseException::class)
            => ['kind' => 'unreadable', 'status' => 502, 'title' => 'Furni.info sent an answer this site couldn’t read', 'message' => 'Part of it wasn’t in the shape this site expects, so nothing is shown rather than something wrong. It has been logged.'],
        // Furni.info answered 503: reached, and this is briefly unavailable. Said without a reason,
        // since the answer gives none (it can be maintenance, load, or an erasure being applied).
        $is(TemporarilyUnavailableException::class)
            => ['kind' => 'unavailable', 'status' => 503, 'title' => 'This isn’t available for a moment', 'message' => 'Furni.info answered, but can’t serve this right now. That isn’t a sign that it doesn’t exist. Please try again in a minute.'],
        // No usable answer at all (no response, a gateway error): unreachable.
        $is(FurniException::class)
            => ['kind' => 'unavailable', 'status' => 503, 'title' => 'Furni.info can’t be reached right now', 'message' => 'This is a problem getting the data, not a sign that it doesn’t exist. Please try again shortly.'],
        default => ['kind' => 'internal', 'status' => 500, 'title' => 'Something broke on our side', 'message' => 'This page hit a problem in the site’s own code. It has been logged.'],
    };
}

/** Writes a failure to var/log (never to the page). SDK messages carry no credentials. */
function log_failure(Throwable $e): void
{
    $dir = site_config()['var_dir'].'/log';
    if (! is_dir($dir)) {
        @mkdir($dir, 0o775, true);
    }
    $page = is_string($_SERVER['SCRIPT_NAME'] ?? null) ? $_SERVER['SCRIPT_NAME'] : 'cli';
    @file_put_contents($dir.'/site.log', sprintf("[%s] %s %s: %s\n", gmdate('c'), $page, $e::class, str_replace("\n", ' ', $e->getMessage())), FILE_APPEND | LOCK_EX);
}
