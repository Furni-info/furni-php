<?php

declare(strict_types=1);

/*
 * A bounded live smoke pass: renders a few pages in LIVE mode, exactly as a visitor would get them,
 * and reports what each cost.
 *
 *     php bin/live-smoke.php [--cap=10]
 *
 * - Uses config.local.php's live credentials (it refuses to run in fixture mode).
 * - Hard budget: at most --cap SDK HTTP dispatches in total (default 10). Retries are disabled,
 *   so a failure is one dispatch and nothing more. A request beyond the cap is refused before it
 *   is sent, and the page shows that as an error.
 * - Warms the site's own file cache (var/cache/furni), so browsing the same pages afterwards
 *   makes no new API requests while the answers are fresh.
 * - Never prints credentials. Every rendered page is checked for the key and header values.
 *
 * Needs a CA bundle on Windows: run it as `php -d curl.cainfo=… -d openssl.cafile=… bin/live-smoke.php`.
 */

use Furni\Cache\Cache;
use Furni\Exceptions\TransportException;
use Furni\Furni;
use Furni\Http\GuzzleTransport;
use Furni\Http\Request as SdkRequest;
use Furni\Http\Response as SdkResponse;
use Furni\Http\Transport;
use Furni\Profile;
use FurniClub\ClientFactory;
use FurniClub\Config;
use FurniClub\Request;
use FurniClub\Site;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

$cap = 10;
// The $argv global is not guaranteed to exist (it depends on register_argc_argv): read $_SERVER.
$arguments = is_array($_SERVER['argv'] ?? null) ? array_slice($_SERVER['argv'], 1) : [];
foreach ($arguments as $arg) {
    if (is_string($arg) && preg_match('/^--cap=(\d+)$/', $arg, $m)) {
        $cap = (int) $m[1];
    }
}

$config = Config::load($root);
if ($config->isFixture() || $config->problems !== [] || $config->apiKey() === null) {
    fwrite(STDERR, "Live smoke NOT run: config.local.php must select live mode with complete credentials.\n".implode("\n", $config->problems)."\n");
    exit(1);
}

/** Counts every dispatch and refuses any beyond the cap, before it reaches the network. */
$budget = new class (new GuzzleTransport(5.0, 20.0), $cap) implements Transport {
    /** @var list<string> */
    public array $log = [];

    public function __construct(private readonly Transport $inner, private readonly int $cap) {}

    public function send(SdkRequest $request): SdkResponse
    {
        if (count($this->log) >= $this->cap) {
            throw new TransportException("Live smoke budget of {$this->cap} dispatches reached; not sent.", $request);
        }
        $line = $request->method.' '.preg_replace('~^https?://[^/]+~', '', $request->url);
        try {
            $response = $this->inner->send($request);
        } catch (TransportException $e) {
            $this->log[] = $line.' → no response';

            throw $e;
        }
        $this->log[] = $line.' → '.$response->status;

        return $response;
    }

    public function sendConcurrently(array $requests, int $maxInFlight): array
    {
        $out = [];
        foreach ($requests as $request) {
            try {
                $out[] = $this->send($request);
            } catch (TransportException $e) {
                $out[] = $e;
            }
        }

        return $out;
    }
};

$client = Furni::client(
    $config->apiKey(),
    baseUrl: $config->baseUrl,
    appName: ClientFactory::APP_NAME,
    headers: $config->headers(),
    transport: $budget,
    profile: Profile::interactive()->with(name: 'smoke', transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0),
    cache: Cache::files($config->varDir('cache/furni')),
);
$site = new Site($config, static fn() => $client);
$secrets = array_filter([$config->apiKey(), ...array_values($config->headers())], static fn(?string $s): bool => $s !== null && strlen($s) >= 4);

$featured = $config->featuredBundle;
$pages = ['/furni?hotel=nl', '/furni/throne?hotel=nl', '/?hotel=nl'];
if ($featured !== null) {
    $pages[] = '/bundles/'.rawurlencode($featured).'?hotel=nl';
}
$pages[] = '/crafting?hotel=nl';

$status = 0;
foreach ($pages as $path) {
    $before = count($budget->log);
    $response = $site->handle(Request::to($path));
    foreach ($secrets as $secret) {
        if (str_contains($response->body, (string) $secret)) {
            fwrite(STDERR, "FAIL: a credential appeared in the page for $path. Output withheld.\n");
            exit(2);
        }
    }
    preg_match('~<h1[^>]*>(.*?)</h1>~s', $response->body, $h1);
    printf("%-40s HTTP %d  %d dispatch(es)  “%s”\n", $path, $response->status, count($budget->log) - $before, html_entity_decode(trim(strip_tags($h1[1] ?? '')), ENT_QUOTES));
    foreach (array_slice($budget->log, $before) as $line) {
        echo "    $line\n";
    }
    $status = $response->status >= 500 ? 1 : $status;
}
printf("\nTotal SDK dispatches: %d of a cap of %d (retries disabled).\n", count($budget->log), $cap);
exit($status);
