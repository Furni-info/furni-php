<?php

declare(strict_types=1);

namespace Furni;

use Furni\Cache\CachePolicy;
use Furni\Cache\CacheStore;
use Furni\Cache\MemoryStore;
use Furni\Cache\Psr16Store;
use Furni\Http\Transport;
use Furni\Support\Clock;
use Furni\Support\Sleeper;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use SensitiveParameter;

/**
 * The front door.
 *
 * ```php
 * $client = Furni::client(getenv('FURNI_API_KEY'));
 * $anon   = Furni::client();          // keyless operations only (health, changelog, coverage, figures)
 * ```
 */
final class Furni
{
    private function __construct() {}

    /**
     * @param string|null           $apiKey         your Furni.info API key
     * @param string                $baseUrl        the API root; the default is production
     * @param string|null           $appName        your product token, e.g. "MyFansite/2.1", sent in the User-Agent
     * @param array<string, string> $headers        extra headers for every request (SDK-managed headers are reserved)
     * @param Transport|null        $transport      a custom transport, e.g. {@see \Furni\Testing\MockTransport} in tests
     * @param Profile|null          $profile        how long the SDK may wait; Profile::interactive() by default
     * @param float|null            $connectTimeout seconds; overrides the profile
     * @param float|null            $timeout        seconds per request; overrides the profile
     * @param Clock|null            $clock          for tests: e.g. Furni\Testing\FakeClock
     * @param Sleeper|null          $sleeper        for tests: e.g. Furni\Testing\FakeSleeper (no real waiting)
     * @param CacheStore|CacheInterface|null $cache where representations are cached: process memory by
     *                                              default; `Cache::files($dir)`, any PSR-16 cache, or
     *                                              `Cache::none()`
     * @param bool                  $partitionCacheByKey keep cached representations per API key
     * @param int                   $cacheRetention seconds a stale representation is kept for revalidation
     * @param int|null              $fanOutLimit    relation requests one terminal may make (default 100; null: none)
     * @param LoggerInterface|null  $logger         a PSR-3 logger: one debug line per request, warnings for retries,
     *                                              429s, 5xx and failures; never a key, header or body
     * @param Diagnostics\RepeatedRequests|null $repeatedRequests opt-in: warn when the same uncacheable request is
     *                                              sent more than 10 times in a second (see RepeatedRequests)
     * @param string|null           $feedToken      your app's feed token (`ft_…`), for `->follow()`; public data, but
     *                                              your usage record: kept out of every diagnostic like the key
     * @param Erasures\ErasedSubjects|null $erasedSubjects opt-in: the Habbos your app recorded as erased; the SDK then
     *                                              never serves its own cached copy of their `/users/{id}` resources
     *                                              and `follow()` drops events naming them (off by default)
     */
    public static function client(
        #[SensitiveParameter]
        ?string $apiKey = null,
        string $baseUrl = Config::DEFAULT_BASE_URL,
        ?string $appName = null,
        array $headers = [],
        ?Transport $transport = null,
        ?Profile $profile = null,
        ?float $connectTimeout = null,
        ?float $timeout = null,
        ?Clock $clock = null,
        ?Sleeper $sleeper = null,
        CacheStore|CacheInterface|null $cache = null,
        bool $partitionCacheByKey = false,
        int $cacheRetention = CachePolicy::DEFAULT_RETENTION,
        ?int $fanOutLimit = Config::DEFAULT_FAN_OUT_LIMIT,
        ?LoggerInterface $logger = null,
        ?Diagnostics\RepeatedRequests $repeatedRequests = null,
        #[SensitiveParameter]
        ?string $feedToken = null,
        ?Erasures\ErasedSubjects $erasedSubjects = null,
    ): Client {
        return new Client(
            new Config($apiKey, $baseUrl, $appName, $headers, $connectTimeout, $timeout, $profile, $partitionCacheByKey, $cacheRetention, $fanOutLimit, $repeatedRequests, $feedToken, $erasedSubjects),
            $transport,
            $clock,
            $sleeper,
            match (true) {
                $cache instanceof CacheStore => $cache,
                $cache instanceof CacheInterface => new Psr16Store($cache),
                default => new MemoryStore(),
            },
            $logger,
        );
    }
}
