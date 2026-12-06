<?php

declare(strict_types=1);

namespace FurniClubV2\Fixtures;

use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;

/**
 * Sample mode's erasure notices (10-feeds `GET /v1/erasures`): three notices, oldest first, a cursor on
 * every page, an inclusive `since`. Shaped like the SDK's own tests of the route. The Habbos are the sample
 * ones, so running the job in sample mode visibly purges what the sample pages cached.
 */
final class ErasuresSample
{
    /** @return list<array{id: string, hotel: string, habbo: string, issued_at: string}> */
    public static function notices(): array
    {
        return [
            ['id' => 'N0001', 'hotel' => 'nl', 'habbo' => UserFixtures::RECLUSE, 'issued_at' => '2026-11-01T10:00:00Z'],
            ['id' => 'N0002', 'hotel' => 'nl', 'habbo' => UserFixtures::UNVISITED, 'issued_at' => '2026-11-10T10:00:00Z'],
            ['id' => 'N0003', 'hotel' => 'nl', 'habbo' => UserFixtures::UNCOLLECTED, 'issued_at' => '2026-11-20T10:00:00Z'],
        ];
    }

    public function send(Request $request): Response
    {
        $q = MockTransport::queryOf($request);
        $rows = array_values(array_filter(self::notices(), static fn(array $n): bool => ! isset($q['since']) || $n['issued_at'] >= $q['since']));
        $offset = (int) ltrim($q['cursor'] ?? 'c0', 'c');
        $limit = (int) ($q['limit'] ?? 200);
        $slice = array_slice($rows, $offset, $limit);
        $data = array_map(static fn(array $n): array => ['id' => $n['id'], 'subject' => ['kind' => 'user', 'id' => $n['habbo'], 'hotel' => $n['hotel']], 'issued_at' => $n['issued_at']], $slice);

        return MockResponse::envelope($data, MockResponse::meta([
            'coverage' => ['dataset' => 'erasures', 'hotels' => ['nl'], 'since' => null, 'cadence_class' => 'warm', 'oldest_available' => '2025-11-28T00:00:00Z'],
            'page' => ['count' => count($slice), 'limit' => $limit, 'next_cursor' => 'c'.($offset + count($slice))],
            'availability' => $rows === [] ? ['state' => 'known_empty', 'reason' => 'no-notices'] : ['state' => 'available'],
        ]), ['Cache-Control' => 'private, no-store']);
    }
}
