<?php

declare(strict_types=1);

namespace FurniClub;

use Furni\Config as SdkConfig;
use Furni\Hotel;

/**
 * The site's configuration: `config.local.php` (ignored by git), with API credentials optionally
 * taken from the process environment or a dotenv file. Nothing here is ever printed: credentials
 * are redacted from debug output, and problems are reported by name, never by value.
 *
 * Precedence for each credential: an explicit value in `config.local.php`, then the process
 * environment (`FURNI_API_KEY`, `FURNI_API_BASE_URL`, `FURNI_API_HEADERS`), then `api.env_file`.
 */
final class Config
{
    public const MODE_FIXTURE = 'fixture';
    public const MODE_LIVE = 'live';

    /**
     * @param array<string, string> $headers
     * @param list<string>          $problems
     */
    private function __construct(
        public readonly string $root,
        public readonly string $mode,
        #[\SensitiveParameter]
        private readonly ?string $apiKey,
        public readonly string $baseUrl,
        #[\SensitiveParameter]
        private readonly array $headers,
        public readonly Hotel $hotel,
        public readonly ?string $imageBase,
        public readonly ?string $featuredBundle,
        public readonly ?string $featuredRoomSpec,
        public readonly array $problems,
    ) {}

    /**
     * @param array<string, string>|null $environment defaults to the process environment
     */
    public static function load(string $root, ?array $environment = null): self
    {
        $file = $root.'/config.local.php';
        $local = is_file($file) ? require $file : [];

        return self::fromArray($root, is_array($local) ? $local : [], $environment ?? getenv());
    }

    /**
     * @param array<mixed>          $config
     * @param array<string, string> $environment
     */
    public static function fromArray(string $root, array $config, array $environment = []): self
    {
        $problems = [];
        $mode = $config['mode'] ?? self::MODE_FIXTURE;
        if ($mode !== self::MODE_FIXTURE && $mode !== self::MODE_LIVE) {
            $problems[] = 'mode must be "fixture" or "live".';
            $mode = self::MODE_LIVE;   // never fall back to fixtures silently
        }

        $api = is_array($config['api'] ?? null) ? $config['api'] : [];
        $envFile = is_string($api['env_file'] ?? null) ? EnvFile::read($api['env_file']) : [];
        $fromEnvironment = static function (string $name) use ($environment, $envFile): ?string {
            foreach ([$environment[$name] ?? null, $envFile[$name] ?? null] as $candidate) {
                if (is_string($candidate) && $candidate !== '') {
                    return $candidate;
                }
            }

            return null;
        };
        $pick = static fn(string $key, string $name): ?string => is_string($api[$key] ?? null) && $api[$key] !== '' ? $api[$key] : $fromEnvironment($name);

        $key = $pick('key', 'FURNI_API_KEY');
        $baseUrl = $pick('base_url', 'FURNI_API_BASE_URL') ?? SdkConfig::DEFAULT_BASE_URL;
        $headers = [];
        if (is_array($api['headers'] ?? null) && $api['headers'] !== []) {
            $rawHeaders = $api['headers'];
        } else {
            $json = $fromEnvironment('FURNI_API_HEADERS');
            $rawHeaders = $json === null ? [] : json_decode($json, true);
            if (! is_array($rawHeaders)) {
                $problems[] = 'FURNI_API_HEADERS is not a JSON object of header => value (its contents are not shown).';
                $rawHeaders = [];
            }
        }
        foreach ($rawHeaders as $name => $value) {
            if (! is_string($name) || ! is_string($value) || $value === '') {
                $problems[] = 'Every extra API header needs a non-empty string value (values are not shown).';
                continue;
            }
            $headers[$name] = $value;
        }

        if ($mode === self::MODE_LIVE) {
            if ($key === null) {
                $problems[] = 'Live mode needs an API key: set api.key, FURNI_API_KEY, or api.env_file.';
            }
            if (parse_url($baseUrl, PHP_URL_SCHEME) !== 'https') {
                $problems[] = 'The API base URL must use https.';
            }
        }

        $hotel = Hotel::tryFrom(is_string($config['hotel'] ?? null) ? strtolower($config['hotel']) : 'nl');
        if ($hotel === null || $hotel === Hotel::Unrecognized) {
            $problems[] = 'hotel must be one of: '.implode(', ', Hotels::codes()).'.';
            $hotel = Hotel::NL;
        }

        // 'render' (the default): the SDK's render() URLs at the API host (sample mode: the public API's, keyless).
        // 'furni-v0', the retired experimental renderer's old name, now means 'render'. 'off': placeholders only.
        $images = $config['images'] ?? 'render';
        $imageBase = match (true) {
            $images === 'render' || $images === 'furni-v0' => $mode === self::MODE_LIVE ? $baseUrl : SdkConfig::DEFAULT_BASE_URL,
            default => null,
        };
        if (! in_array($images, ['render', 'furni-v0', 'off', false], true)) {
            $problems[] = 'images must be "render" or "off".';
        }

        $featured = is_array($config['featured'] ?? null) ? $config['featured'] : [];
        $featuredBundle = is_string($featured['bundle'] ?? null) && $featured['bundle'] !== '' ? $featured['bundle'] : null;
        $featuredRoom = is_string($featured['room_spec'] ?? null) && $featured['room_spec'] !== '' ? $featured['room_spec'] : null;
        if ($mode === self::MODE_FIXTURE && $featuredBundle === null) {
            // The sample dataset's bundle, and a room arranged from exactly its items.
            $featuredBundle = 'sample_picnic_room';
            $featuredRoom = FeaturedRoom::PICNIC_SPEC;
        }

        return new self($root, $mode, $key, $baseUrl, $headers, $hotel, $imageBase, $featuredBundle, $featuredRoom, $problems);
    }

    public function isFixture(): bool
    {
        return $this->mode === self::MODE_FIXTURE;
    }

    /** @internal for the client factory only */
    public function apiKey(): ?string
    {
        return $this->apiKey;
    }

    /**
     * @internal for the client factory only
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function varDir(string $sub = ''): string
    {
        return $this->root.'/var'.($sub === '' ? '' : '/'.$sub);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['mode' => $this->mode, 'baseUrl' => $this->baseUrl, 'apiKey' => $this->apiKey === null ? null : '[redacted]', 'headers' => array_keys($this->headers), 'hotel' => $this->hotel->value];
    }
}
