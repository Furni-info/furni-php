<?php

declare(strict_types=1);

namespace FurniClubV2\Fixtures;

use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;

/**
 * Sample mode's composed rooms: create, list, show and delete, kept in a JSON file so that
 * a room saved in one page view is there in the next. Like the real route: the id is a digest of the spec
 * (the same spec has the same id, and answers 200 instead of 201 the second time), a room is yours only if
 * you stored it, and a store over its quota answers 429 quota-exceeded. The public render URLs point at
 * this site's own sample renderer. Not the API: only the shapes are.
 */
final class ComposedRoomsSample
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    public const QUOTA = 10;

    public function __construct(private readonly string $file) {}

    public function send(Request $request, string $path): Response
    {
        $store = $this->read();
        $id = preg_match('~^/rooms/composed/([^/]+)$~', $path, $m) === 1 ? rawurldecode($m[1]) : null;

        if ($request->method === 'POST' && $id === null) {
            return $this->create($request, $store);
        }
        if ($request->method === 'GET' && $id === null) {
            $rooms = array_reverse(array_values($store));
            parse_str((string) parse_url($request->url, PHP_URL_QUERY), $query);
            $custom = is_string($query['custom_id'] ?? null) ? $query['custom_id'] : null;
            $rooms = array_values(array_filter($rooms, static fn(array $r): bool => $custom === null || ($r['custom_id'] ?? null) === $custom));

            return $this->answer(200, array_map(fn(array $r): array => $this->present($r, false), $rooms), count($rooms));
        }
        if ($id !== null && isset($store[$id])) {
            if ($request->method === 'GET') {
                return $this->answer(200, $this->present($store[$id], true), 1);
            }
            if ($request->method === 'DELETE') {
                unset($store[$id]);
                $this->write($store);

                return $this->answer(200, ['deleted' => true, 'id' => $id], 1);
            }
        }

        return MockResponse::problem(404, 'unknown-room', 'This room is not stored by this app.');
    }

    /** @param array<string, array<string, mixed>> $store */
    private function create(Request $request, array $store): Response
    {
        $body = json_decode((string) $request->body, true);
        if (! is_array($body) || ! is_array($body['spec'] ?? null)) {
            return MockResponse::problem(422, 'invalid-spec', 'A spec is required.');
        }
        $id = self::digest($body['spec']);
        if (isset($store[$id])) {
            return $this->answer(200, $this->present($store[$id], true), 1);
        }
        if (count($store) >= self::QUOTA) {
            return MockResponse::problem(429, 'quota-exceeded', 'The stored-room quota is full.');
        }
        $store[$id] = ['id' => $id, 'custom_id' => $body['custom_id'] ?? null, 'meta' => $body['meta'] ?? null, 'created_at' => gmdate('Y-m-d\\TH:i:s\\Z'), 'spec' => $body['spec']];
        $this->write($store);

        return $this->answer(201, $this->present($store[$id], true), 1);
    }

    /**
     * @param array<string, mixed> $room
     *
     * @return array<string, mixed>
     */
    private function present(array $room, bool $withSpec): array
    {
        $id = is_string($room['id'] ?? null) ? $room['id'] : '';
        $render = static fn(string $ext): string => '/render-sample.php/render/room/'.$id.'.'.$ext;

        return ['id' => $id, 'custom_id' => $room['custom_id'], 'meta' => $room['meta'], 'created_at' => $room['created_at'], 'render' => ['png' => $render('png'), 'webp' => $render('webp'), 'apng' => $render('apng')]]
            + ($withSpec ? ['spec' => $room['spec']] : []);
    }

    private function answer(int $status, mixed $data, int $count): Response
    {
        $r = MockResponse::envelope($data, MockResponse::meta(['page' => ['count' => $count, 'limit' => 50, 'next_cursor' => null]]));

        return new Response($status, $r->headers, $r->body);
    }

    /**
     * A spec's digest as 26 Crockford base32 characters: the same spec, the same id.
     *
     * @param array<array-key, mixed> $spec
     */
    private static function digest(array $spec): string
    {
        $hash = hash('sha256', (string) json_encode($spec, JSON_UNESCAPED_SLASHES), true);
        $bits = '';
        foreach (str_split(substr($hash, 0, 17)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $id = '';
        for ($i = 0; $i < 26; ++$i) {
            $id .= substr(self::ALPHABET, (int) bindec(substr($bits, $i * 5, 5)), 1);
        }

        return $id;
    }

    /** @return array<string, array<string, mixed>> */
    private function read(): array
    {
        $data = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : [];
        $store = [];
        foreach (is_array($data) ? $data : [] as $id => $room) {
            if (! is_string($id) || ! is_array($room)) {
                continue;
            }
            $fields = [];
            foreach ($room as $key => $value) {
                if (is_string($key)) {
                    $fields[$key] = $value;
                }
            }
            $store[$id] = $fields;
        }

        return $store;
    }

    /** @param array<string, array<string, mixed>> $store */
    private function write(array $store): void
    {
        if (! is_dir(dirname($this->file))) {
            @mkdir(dirname($this->file), 0700, true);
        }
        file_put_contents($this->file, json_encode($store, JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
