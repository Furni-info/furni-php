<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * An RFC 7807 problem document exactly as Furni.info sent it.
 *
 * Known members are typed; anything else is kept in {@see Problem::$extensions}, and the untouched
 * body is always available through {@see Problem::toArray()}.
 */
final readonly class Problem
{
    public const TYPE_PREFIX = 'https://api.furni.info/errors/';

    private const KNOWN = ['type', 'title', 'status', 'detail', 'instance', 'hotel', 'param', 'retry_after_s', 'layer', 'request_id'];

    /**
     * @param array<string, mixed> $extensions members this SDK version does not model
     * @param array<string, mixed> $raw        the body as received
     */
    private function __construct(
        public ?string $type,
        public ?string $slug,
        public ?string $title,
        public ?int $status,
        public ?string $detail,
        public ?string $instance,
        public ?string $hotel,
        public ?string $param,
        public ?int $retryAfterSeconds,
        public ?string $layer,
        public ?string $requestId,
        public array $extensions,
        private array $raw,
    ) {}

    /**
     * Lenient by design: a problem body is diagnostic information, so a malformed member is dropped
     * (and stays visible in toArray()) rather than hiding the error that is being reported.
     *
     * @param array<array-key, mixed> $body
     */
    public static function fromArray(array $body): self
    {
        $string = static fn(string $k): ?string => isset($body[$k]) && is_string($body[$k]) ? $body[$k] : null;
        $int = static fn(string $k): ?int => isset($body[$k]) && is_int($body[$k]) ? $body[$k] : null;

        $type = $string('type');
        $slug = null;
        if ($type !== null && str_starts_with($type, self::TYPE_PREFIX)) {
            $candidate = substr($type, strlen(self::TYPE_PREFIX));
            $slug = $candidate === '' ? null : $candidate;
        }

        $extensions = [];
        $raw = [];
        foreach ($body as $key => $value) {
            $raw[(string) $key] = $value;
            if (! in_array((string) $key, self::KNOWN, true)) {
                $extensions[(string) $key] = $value;
            }
        }

        return new self(
            type: $type,
            slug: $slug,
            title: $string('title'),
            status: $int('status'),
            detail: $string('detail'),
            instance: $string('instance'),
            hotel: $string('hotel'),
            param: $string('param'),
            retryAfterSeconds: $int('retry_after_s'),
            layer: $string('layer'),
            requestId: $string('request_id'),
            extensions: $extensions,
            raw: $raw,
        );
    }

    /**
     * The problem body exactly as received.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->raw;
    }
}
