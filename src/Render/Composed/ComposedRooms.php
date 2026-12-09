<?php

declare(strict_types=1);

namespace Furni\Render\Composed;

use Furni\Exceptions\UnexpectedResponseException;
use Furni\Execution\ResponseDecoder;
use Furni\Http\Headers;
use Furni\Http\QueryString;
use Furni\Http\Request;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Render\Room\RoomSpec;
use Furni\Runtime;
use Generator;

/**
 * `$client->composedRooms()`: rooms your app stores once and renders by a stable id.
 * The one write surface of the render contract: creating and deleting need a **secret** key (a
 * publishable key gets `SecretKeyRequiredException`); reading works with either. The render URLs
 * a room carries are public: your end users never need a key.
 *
 * ```php
 * $saved = $client->composedRooms()->create($spec, customId: 'user:8172:draft-2', meta: ['title' => 'Beach']);
 * echo $saved->room->png;                                   // embed anywhere
 * $client->composedRooms()->get($saved->room->id)->spec;    // round-trip, then re-create a variant
 * ```
 *
 * A spec cannot change in place: creating a variant gives a new id. The same spec twice gives the
 * same id (`created: false` the second time), so a retry after a lost answer is safe.
 */
final class ComposedRooms
{
    /** @internal */
    public function __construct(private readonly Runtime $runtime) {}

    /**
     * Stores a spec (cost 3). The documented limits are checked first (body 512 KB, 2,000 items, 500
     * wall items, `meta` 2 KB, `custom_id` format) and throw the same exceptions the server would.
     *
     * @param array<array-key, mixed>|null $meta opaque display payload, at most 2 KB, stored and returned verbatim
     *
     * @throws \Furni\Exceptions\SecretKeyRequiredException with a publishable key
     * @throws \Furni\Exceptions\QuotaExceededException      when the app's stored-room quota is full (`limits.stored_rooms`)
     */
    public function create(RoomSpec $spec, ?string $customId = null, ?array $meta = null): ComposedRoomSaved
    {
        $payload = ['spec' => $spec->toArray()];
        if ($customId !== null) {
            $payload['custom_id'] = $customId;
        }
        if ($meta !== null) {
            $payload['meta'] = $meta === [] ? new \stdClass() : $meta;
        }
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        ComposedRoomLimits::check($spec, $customId, $meta, $body);

        $envelope = ResponseDecoder::envelope($this->runtime->send(new Request(
            'POST',
            $this->url(''),
            new Headers(['Content-Type' => 'application/json', 'Accept' => 'application/json']),
            operation: 'rooms.composed.create',
            body: $body,
        )), $this->runtime->redactor);

        return new ComposedRoomSaved($this->room($envelope->data, $envelope->response), $envelope->response->status() === 201);
    }

    /** One of your stored rooms, with its `spec`. `404 unknown-room` when the id is not yours (its public render URL may still work). */
    public function get(string $id): ComposedRoom
    {
        $envelope = ResponseDecoder::envelope($this->runtime->send(new Request('GET', $this->url('/'.rawurlencode($id)), operation: 'rooms.composed.show')), $this->runtime->redactor);

        return $this->room($envelope->data, $envelope->response);
    }

    /**
     * Your stored rooms, newest first, without their specs.
     *
     * @param string|null $customId exact-match filter (key it to your user or project)
     * @param int|null    $limit    1–200; omitted: the server's default (50)
     * @param string|null $cursor   a page's `nextCursor`, unchanged
     *
     * @return array{rooms: list<ComposedRoom>, nextCursor: ?string}
     */
    public function page(?string $customId = null, ?int $limit = null, ?string $cursor = null): array
    {
        $query = array_filter([
            'custom_id' => $customId,
            'limit' => $limit === null ? null : (string) max(1, min(200, $limit)),
            'cursor' => $cursor,
        ], static fn(?string $v): bool => $v !== null);
        $qs = QueryString::build($query);
        $envelope = ResponseDecoder::envelope($this->runtime->send(new Request('GET', $this->url($qs === '' ? '' : '?'.$qs), operation: 'rooms.composed.index')), $this->runtime->redactor);
        if (! is_array($envelope->data) || ! array_is_list($envelope->data)) {
            throw new UnexpectedResponseException('Expected a list of composed rooms in `data`.', $envelope->response);
        }
        try {
            $rooms = Reader::of(['data' => $envelope->data])->listOf('data', ComposedRoom::fromReader(...));
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $envelope->response, $e);
        }

        return ['rooms' => $rooms, 'nextCursor' => $envelope->meta->page?->nextCursor];
    }

    /**
     * Every stored room (or those with this `custom_id`), lazily, 200 a page.
     *
     * @return Generator<int, ComposedRoom>
     */
    public function stream(?string $customId = null): Generator
    {
        $cursor = null;
        do {
            $page = $this->page($customId, 200, $cursor);
            yield from $page['rooms'];
            $cursor = $page['nextCursor'];
        } while ($cursor !== null && $page['rooms'] !== []);
    }

    /**
     * Removes your claim on a room. Its public render URL answers `404` only when yours was the last
     * claim on that content-addressed room. Secret key only.
     *
     * @throws \Furni\Exceptions\SecretKeyRequiredException with a publishable key
     */
    public function delete(string $id): void
    {
        ResponseDecoder::envelope($this->runtime->send(new Request('DELETE', $this->url('/'.rawurlencode($id)), operation: 'rooms.composed.delete')), $this->runtime->redactor);
    }

    private function url(string $suffix): string
    {
        return $this->runtime->config->baseUrl.'/rooms/composed'.$suffix;
    }

    private function room(mixed $data, \Furni\Http\ResponseInfo $response): ComposedRoom
    {
        if (! is_array($data) || array_is_list($data)) {
            throw new UnexpectedResponseException('Expected a composed room object in `data`.', $response);
        }
        try {
            return ComposedRoom::fromReader(Reader::of($data));
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $response, $e);
        }
    }
}
