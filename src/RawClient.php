<?php

declare(strict_types=1);

namespace Furni;

use BackedEnum;
use DateTimeInterface;
use DateTimeZone;
use Furni\Cache\CacheMode;
use Furni\Execution\ResponseDecoder;
use Furni\Http\PathEncoder;
use Furni\Http\QueryString;
use Furni\Http\Request;
use Furni\Operations\Operations;
use InvalidArgumentException;

/**
 * The escape hatch: call any Furni.info path directly, through the same pipeline as everything
 * else (authentication, headers and, as they land, caching, retries and rate-limit tracking).
 *
 * ```php
 * $result = $client->raw()->get('/furni/throne', ['hotel' => 'nl']);
 * $result->data();                    // `data` exactly as received
 * $result->meta()->freshness->asOf;   // typed meta
 * $result->response()->requestId();
 * ```
 *
 * Errors throw the same typed exceptions as the rest of the SDK. Paths are relative to the base URL.
 * A raw client honours the context it was taken from: `$client->withProfile(Profile::background())->raw()`
 * waits according to the background profile and `$client->withCache(Cache::revalidate())->raw()`
 * revalidates, sharing the client's runtime (and so its cache).
 */
final class RawClient
{
    /**
     * @internal
     *
     * @param Profile|null   $profile the profile of the context this raw client was taken from (null: the client's)
     * @param CacheMode|null $cache   that context's cache mode (null: default)
     */
    public function __construct(
        private readonly Runtime $runtime,
        private readonly ?Profile $profile = null,
        private readonly ?CacheMode $cache = null,
    ) {}

    /**
     * @param string                    $path  e.g. '/furni/rare_dragonlamp*3' (segments are percent-encoded for you)
     * @param array<string, mixed>      $query scalars, bools, DateTimeInterface, enums or lists; nulls are skipped
     */
    public function get(string $path, array $query = []): RawResult
    {
        if (! str_starts_with($path, '/')) {
            throw new InvalidArgumentException(sprintf('Raw paths start with "/" and are relative to the base URL, e.g. "/furni/throne"; got "%s".', $path));
        }
        if (str_contains($path, '?')) {
            throw new InvalidArgumentException('Pass query parameters through the $query argument, not in the path.');
        }
        $basePath = rtrim((string) parse_url($this->runtime->config->baseUrl, PHP_URL_PATH), '/');
        if ($basePath !== '' && str_starts_with($path, $basePath.'/')) {
            throw new InvalidArgumentException(sprintf(
                'Raw paths are relative to the base URL (%s): use "%s", not "%s".',
                $this->runtime->config->baseUrl,
                substr($path, strlen($basePath)),
                $path,
            ));
        }

        $path = PathEncoder::normalize($path);
        $operation = Operations::matchPath($path);
        $queryString = QueryString::build(self::serialize($query));

        $request = new Request(
            method: 'GET',
            url: $this->runtime->config->baseUrl.$path.($queryString === '' ? '' : '?'.$queryString),
            operation: $operation?->id,
            // Known operations follow their contract; unknown paths get the key when there is one.
            requiresKey: $operation !== null ? $operation->keyed : $this->runtime->config->hasApiKey(),
        );

        return new RawResult(ResponseDecoder::envelope($this->runtime->send($request, $this->profile, null, $this->cache), $this->runtime->redactor));
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array<string, string>
     */
    private static function serialize(array $query): array
    {
        $out = [];
        foreach ($query as $name => $value) {
            if ($value === null) {
                continue;
            }
            $out[$name] = self::value($name, $value);
        }

        return $out;
    }

    private static function value(string $name, mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_string($value) => (string) $value,
            is_float($value) => rtrim(rtrim(sprintf('%.10F', $value), '0'), '.'),
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof DateTimeInterface => \DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            is_array($value) => implode(',', array_map(static fn(mixed $v): string => self::value($name, $v), $value)),
            default => throw new InvalidArgumentException(sprintf('Query parameter "%s" has an unsupported value of type %s.', $name, get_debug_type($value))),
        };
    }
}
