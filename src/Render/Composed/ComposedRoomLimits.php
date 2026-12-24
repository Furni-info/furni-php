<?php

declare(strict_types=1);

namespace Furni\Render\Composed;

use Furni\Exceptions\ExceptionMapper;
use Furni\Exceptions\FurniApiException;
use Furni\Exceptions\Problem;
use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Render\Room\RoomSpec;

/**
 * The documented limits of a composed room, checked before a cost-3 request is sent. A violation
 * throws the very exception the server's `422`/`413` would (same class, same slug), built locally:
 * its message says so and it carries no request id. The server stays authoritative; its limits
 * can change without a version bump, so these are the documented numbers, not an promise.
 *
 * @internal
 */
final class ComposedRoomLimits
{
    public const BODY_BYTES = 512 * 1024;

    public const ITEMS = 2000;

    public const WALL_ITEMS = 500;

    public const META_BYTES = 2048;

    /** Rows in a plan, and tiles in a row. */
    public const PLAN = 72;

    /** @param array<array-key, mixed>|null $meta */
    public static function check(RoomSpec $spec, ?string $customId, ?array $meta, string $body): void
    {
        if ($customId !== null && preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $customId) !== 1) {
            throw self::local(422, 'invalid-custom-id', 'custom_id is 1–64 of A-Z a-z 0-9 _ . : -.');
        }
        if ($meta !== null) {
            if (array_is_list($meta) && $meta !== []) {
                throw self::local(422, 'invalid-meta', 'meta is a JSON object.');
            }
            if (strlen(json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '') > self::META_BYTES) {
                throw self::local(422, 'meta-too-large', 'meta is at most 2 KB.');
            }
        }
        $stacked = array_sum(array_map(static fn(\Furni\Render\Room\RoomStack $s): int => count($s->items), $spec->stacks));
        if (count($spec->items) + $stacked > self::ITEMS) {
            throw self::local(422, 'too-many-items', 'A room holds at most 2,000 floor items.');
        }
        if (count($spec->wallItems) > self::WALL_ITEMS) {
            throw self::local(422, 'too-many-wall-items', 'A room holds at most 500 wall items.');
        }
        if (strlen($body) > self::BODY_BYTES) {
            throw self::local(413, 'payload-too-large', 'The request body is at most 512 KB.');
        }
        $rows = preg_split('/\r\n|\r|\n/', rtrim($spec->plan, "\r\n")) ?: [];
        if (count($rows) > self::PLAN || max(array_map('strlen', $rows) ?: [0]) > self::PLAN) {
            throw self::local(422, 'invalid-spec', 'plan: at most 72 rows of at most 72 tiles.');
        }
    }

    private static function local(int $status, string $slug, string $detail): FurniApiException
    {
        $body = json_encode(['type' => Problem::TYPE_PREFIX.$slug, 'title' => ucfirst(str_replace('-', ' ', $slug)), 'status' => $status, 'detail' => $detail.' (checked by the SDK before sending)'], JSON_UNESCAPED_SLASHES);

        return ExceptionMapper::fromResponse(new Response($status, new Headers(['Content-Type' => 'application/problem+json']), (string) $body, new Request('POST', 'local://composed-rooms')));
    }
}
