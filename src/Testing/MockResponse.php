<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Exceptions\Problem;
use Furni\Exceptions\TransportException;
use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Builds realistic Furni.info responses for tests.
 */
final class MockResponse
{
    public const REQUEST_ID = '01JAAAAAAAAAAAAAAAAAAAAAAA';

    private function __construct() {}

    /**
     * A 200 envelope. `meta` defaults to a minimal valid meta block.
     *
     * @param array<string, mixed>|null  $meta
     * @param array<string, string>      $headers
     */
    public static function envelope(mixed $data, ?array $meta = null, array $headers = []): Response
    {
        return self::json(200, ['data' => $data, 'meta' => $meta ?? self::meta()], $headers);
    }

    /**
     * A problem+json error response.
     *
     * @param array<string, mixed>  $extensions
     * @param array<string, string> $headers
     */
    public static function problem(int $status, string $slug, string $detail = '', array $extensions = [], array $headers = []): Response
    {
        $body = [
            'type' => Problem::TYPE_PREFIX.$slug,
            'title' => ucfirst(str_replace('-', ' ', $slug)),
            'status' => $status,
            'detail' => $detail !== '' ? $detail : 'Mock problem.',
            'instance' => '/v1/mock',
            'request_id' => self::REQUEST_ID,
        ] + $extensions;

        return new Response($status, new Headers($headers + [
            'Content-Type' => 'application/problem+json',
            'X-Request-Id' => self::REQUEST_ID,
            'Cache-Control' => 'no-store',
            'Vary' => 'Accept',
        ]), (string) json_encode($body, JSON_UNESCAPED_SLASHES));
    }

    /**
     * No response at all (refused, reset, timed out): push it on a `MockTransport` and the request
     * fails with a `TransportException` carrying this reason, exactly as a network failure does. The
     * SDK retries it within the profile (`transportRetries`), so push one per attempt you expect.
     *
     * ```php
     * $transport->push(MockResponse::noResponse('Connection refused'), MockResponse::noResponse('Connection refused'));
     * ```
     */
    public static function noResponse(string $reason = 'Connection refused'): TransportException
    {
        return new TransportException($reason, new Request('GET', 'mock://no-response'));
    }

    /**
     * @param array<string, string> $headers
     */
    public static function json(int $status, mixed $body, array $headers = []): Response
    {
        return new Response($status, new Headers($headers + [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Request-Id' => self::REQUEST_ID,
            'Vary' => 'Accept',
        ]), is_string($body) ? $body : (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * A minimal, contract-valid meta block.
     *
     * @param array<string, mixed> $overrides merged over the top level
     *
     * @return array<string, mixed>
     */
    public static function meta(array $overrides = []): array
    {
        return $overrides + [
            'generated_at' => '2026-09-17T10:00:00Z',
            'freshness' => [
                'as_of' => '2026-09-17T08:12:00Z',
                'as_of_kind' => 'observed',
                'cadence_class' => 'batch',
                'cadence_s' => 14400,
                'next_expected_at' => '2026-09-17T12:12:00Z',
                'age_s' => 6480,
            ],
            'provenance' => ['default' => 'fact'],
            'availability' => ['state' => 'available'],
        ];
    }
}
