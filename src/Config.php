<?php

declare(strict_types=1);

namespace Furni;

use Furni\Exceptions\ConfigurationException;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Immutable client configuration. Most code never touches this directly: {@see Furni::client()}
 * builds it from named arguments.
 */
final class Config
{
    public const DEFAULT_BASE_URL = 'https://api.furni.info/v1';

    /** The default fan-out limit, provisional until integrations produce telemetry. */
    public const DEFAULT_FAN_OUT_LIMIT = 100;

    /** Headers the SDK manages itself and that `headers:` may therefore not set. */
    private const RESERVED_HEADERS = [
        'authorization', 'accept', 'accept-encoding', 'user-agent', 'host', 'content-length', 'content-type',
        'if-none-match', 'if-modified-since', 'connection', 'transfer-encoding',
    ];

    public readonly ?ApiKey $apiKey;

    /** The app's feed token, for `follow()` (null: following a feed throws before any request). */
    public readonly ?Feeds\FeedToken $feedToken;

    public readonly string $baseUrl;

    public readonly Profile $profile;

    /** The extra headers' names; their values are kept like the API key and never dumped. */
    public readonly Http\ExtraHeaders $headers;

    /**
     * @param string|null           $apiKey  a Furni.info API key; omit to use keyless operations only
     * @param string                $baseUrl the API root including its version prefix
     * @param string|null           $appName your application's product token, e.g. "MyFansite/2.1"
     * @param array<string, string> $headers        extra headers sent with every request (for example what
     *                                              a private development perimeter requires); SDK-managed
     *                                              headers cannot be overridden
     * @param Profile|null          $profile        how long the SDK may wait; interactive by default, everywhere
     * @param float|null            $connectTimeout overrides the profile's connect timeout (seconds)
     * @param float|null            $timeout        overrides the profile's per-request timeout (seconds)
     * @param bool                  $partitionCacheByKey keep cached representations per API key (off: Furni.info
     *                                                   marks keyed data public, so sharing is safe)
     * @param int|null              $fanOutLimit    the default ceiling on relation requests one terminal may make
     *                                              (an accidental-N+1 guard, not a quota guarantee); null: none
     * @param int                   $cacheRetention how long stale representations are kept for ETag
     *                                              revalidation, in seconds after they go stale
     * @param Diagnostics\RepeatedRequests|null $repeatedRequests the opt-in repeated-request warning;
     *                                              null (default): off
     */
    public function __construct(
        #[SensitiveParameter]
        ?string $apiKey = null,
        string $baseUrl = self::DEFAULT_BASE_URL,
        public readonly ?string $appName = null,
        #[SensitiveParameter]
        array $headers = [],
        public readonly ?float $connectTimeout = null,
        public readonly ?float $timeout = null,
        ?Profile $profile = null,
        public readonly bool $partitionCacheByKey = false,
        public readonly int $cacheRetention = Cache\CachePolicy::DEFAULT_RETENTION,
        public readonly ?int $fanOutLimit = self::DEFAULT_FAN_OUT_LIMIT,
        public readonly ?Diagnostics\RepeatedRequests $repeatedRequests = null,
        #[SensitiveParameter]
        ?string $feedToken = null,
        /** The opt-in erasure guard (off by default): see {@see Erasures\ErasedSubjects}. */
        public readonly ?Erasures\ErasedSubjects $erasedSubjects = null,
    ) {
        $this->feedToken = $feedToken === null ? null : Feeds\FeedToken::from($feedToken);
        $this->apiKey = $apiKey === null ? null : ApiKey::from($apiKey);
        $this->baseUrl = self::baseUrl($baseUrl);
        $this->headers = Http\ExtraHeaders::from(self::headers($headers));
        $this->profile = $profile ?? Profile::interactive();

        if ($appName !== null && preg_match('#^[!\#$%&\'*+.^_`|~0-9A-Za-z-]+(/[!\#$%&\'*+.^_`|~0-9A-Za-z-]+)?$#', $appName) !== 1) {
            throw new ConfigurationException(sprintf('appName "%s" must be a product token such as "MyFansite/2.1".', $appName));
        }
        if ($fanOutLimit !== null && $fanOutLimit < 0) {
            throw new ConfigurationException('fanOutLimit cannot be negative; use null for no limit.');
        }
        if ($cacheRetention < 0) {
            throw new ConfigurationException('cacheRetention is a number of seconds and cannot be negative.');
        }
        if (($connectTimeout !== null && $connectTimeout <= 0) || ($timeout !== null && $timeout <= 0)) {
            throw new ConfigurationException('Timeouts must be positive numbers of seconds.');
        }
    }

    public function hasApiKey(): bool
    {
        return $this->apiKey !== null;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => $this->apiKey === null ? null : '[redacted]',
            'feedToken' => $this->feedToken === null ? null : '[redacted]',
            'baseUrl' => $this->baseUrl,
            'appName' => $this->appName,
            'headers' => $this->headers->names,
            'connectTimeout' => $this->connectTimeout,
            'timeout' => $this->timeout,
            'profile' => $this->profile->name,
            'partitionCacheByKey' => $this->partitionCacheByKey,
            'cacheRetention' => $this->cacheRetention,
            'fanOutLimit' => $this->fanOutLimit,
            'repeatedRequests' => $this->repeatedRequests === null ? 'off' : "more than {$this->repeatedRequests->threshold} in {$this->repeatedRequests->windowSeconds} s",
        ];
    }

    private static function baseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['https', 'http'], true)) {
            throw new ConfigurationException(sprintf('The base URL "%s" must be an absolute http(s) URL, such as %s.', $url, self::DEFAULT_BASE_URL));
        }
        if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user'])) {
            throw new ConfigurationException('The base URL must not contain credentials, a query or a fragment.');
        }

        return $url;
    }

    /**
     * @param array<array-key, mixed> $headers
     *
     * @return array<string, string>
     */
    private static function headers(#[SensitiveParameter] array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            if (! is_string($name) || ! is_string($value)) {
                throw new ConfigurationException('Extra headers must be a map of header name => string value.');
            }
            if (in_array(strtolower($name), self::RESERVED_HEADERS, true)) {
                throw new ConfigurationException(sprintf('The "%s" header is managed by the SDK and cannot be set through headers:.', $name));
            }
            try {
                new Http\Headers([$name => $value]);
            } catch (InvalidArgumentException $e) {
                throw new ConfigurationException($e->getMessage(), 0, $e);
            }
            $out[$name] = $value;
        }

        return $out;
    }
}
