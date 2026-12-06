<?php

declare(strict_types=1);

/**
 * Verifies the Laravel recipe inside a fresh Laravel application (run by tools/verify-laravel-recipe.sh,
 * never by the SDK's own test suite). Boots the app with the recipe's provider, config, controller
 * and job, swaps the transport for fixtures, and checks each claim the recipe makes.
 */

use App\Jobs\SyncCatalogue;
use App\Jobs\WatchMarket;
use Furni\Client;
use Furni\Http\Transport;
use Furni\Testing\MockTransport;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';

$fixtures = getenv('FURNI_FIXTURES') ?: throw new RuntimeException('FURNI_FIXTURES is not set');
$canned = MockTransport::fixtures($fixtures);
// The fixtures, plus an empty catalogue page for the sync job and the market delta sequence for the watch job.
$market = Furni\Testing\MarketFixtures::deltaTransport();
$transport = new MockTransport(static fn(Furni\Http\Request $request) => match (parse_url($request->url, PHP_URL_PATH)) {
    '/v1/furni' => Furni\Testing\MockResponse::envelope([], Furni\Testing\MockResponse::meta(['page' => ['count' => 0, 'limit' => 500, 'next_cursor' => null]])),
    '/v1/hotels/nl/market/prices' => $market->send($request),
    default => $canned->send($request),
});
$app->instance(Transport::class, $transport);

$kernel = $app->make(HttpKernel::class);
$failures = 0;
$check = static function (bool $ok, string $claim) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ').$claim."\n";
    $failures += $ok ? 0 : 1;
};

$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['furni.key' => 'test-key', 'furni.cache_store' => 'file', 'furni.log_channel' => 'stack', 'furni.warn_repeated_requests' => true]);

echo 'Laravel '.$app->version().' on PHP '.PHP_VERSION."\n";
$check($app['cache']->store('file') instanceof CacheInterface, 'a Laravel cache Repository is a PSR-16 CacheInterface');
$check($app['cache']->store('file') instanceof Repository, '… and the Laravel Repository contract');
$check($app['log']->channel('stack') instanceof LoggerInterface, 'a Laravel log channel is a PSR-3 LoggerInterface');

$client = $app->make(Client::class);
$check($client === $app->make(Client::class), 'the client is one singleton per container');
$check($client->config()->hasApiKey(), 'the key came from config (the environment), not source');

$response = $kernel->handle(Request::create('/furni/nl/throne'));
$body = json_decode((string) $response->getContent(), true);
$check($response->getStatusCode() === 200 && ($body['name'] ?? null) === 'Troon', 'the controller answers 200 with the NL name');
$check(($body['served_from'] ?? null) === 'miss', 'first request: fetched');

$app->forgetInstance(Client::class); // a new PHP request: new container, new client…
$app->forgetScopedInstances();
$again = json_decode((string) $kernel->handle(Request::create('/furni/nl/throne'))->getContent(), true);
$check(($again['served_from'] ?? null) === 'hit', '… still served from the Laravel file cache (persistent store)');
$check(count($transport->sent()) === 1, 'so only one request went out');
$logged = file_exists(storage_path('logs/laravel.log')) ? (string) file_get_contents(storage_path('logs/laravel.log')) : '';
$check(str_contains($logged, 'Furni furni.show GET /v1/furni/throne: 200'), 'the SDK logged its request line to the Laravel channel');
$check(! str_contains($logged, 'test-key'), '… without the key');

$missing = $kernel->handle(Request::create('/furni/nl/no_such_furni'));
$check($missing->getStatusCode() === 404, 'a missing furni is a 404');

$before = count($transport->sent());
(new SyncCatalogue())->handle($app->make(Client::class));
$sync = $transport->sent()[$before] ?? null;
$check($sync !== null && $sync->profile?->name === 'background', 'the job streams under the background profile');
$check(str_contains($sync->url ?? '', 'limit=500'), '… at the maximum page size');
$check(str_contains($sync->url ?? '', 'sort=classname') && ! str_contains($sync->url ?? '', 'changed_since'), '… as a first, full watch() walk');
$check(is_string(Illuminate\Support\Facades\Cache::get('furni.catalogue.watermark')), 'and stores the watermark for the next run, from the API\'s stamps');

$watches = array_values(array_filter($app->make(Illuminate\Console\Scheduling\Schedule::class)->events(), static fn($e) => str_contains((string) $e->description, 'WatchMarket')));
$check(count($watches) === 1 && $watches[0]->expression === '* * * * *' && $watches[0]->withoutOverlapping, 'the scheduler runs one market watch every minute, without overlapping');
(new WatchMarket('nl'))->handle($app->make(Client::class));
$state = Illuminate\Support\Facades\Cache::get('furni.market.watch.nl');
$check(($state['watermark'] ?? null) === Furni\Testing\MarketFixtures::DELTA_W0 && count($state['heads'] ?? []) === 3, 'the first watch run fills the table and stores the API\'s watermark');
(new WatchMarket('nl'))->handle($app->make(Client::class));
$state = Illuminate\Support\Facades\Cache::get('furni.market.watch.nl');
$check(($state['watermark'] ?? null) === Furni\Testing\MarketFixtures::DELTA_W1 && ($state['heads']['sofa_silo'] ?? null)?->currentPrice === 1100, '… and the next run applies the changes from it');
$check(count($market->sent()) === 2, '… with one delta walk per run');

exit($failures === 0 ? 0 : 1);
