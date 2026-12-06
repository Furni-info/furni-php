<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Badges;

use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * Regression: every `ACH_` code
 * carries `achievement {base, level}`, and a code without a level number has `level: null`. The
 * SDK required an int, so a whole `/badges` page failed with UnexpectedResponseException
 * ("required field data[15].achievement.level (absent or null)").
 */
final class LevelLessAchievementBadgeTest extends TestCase
{
    public function test_a_badge_list_with_a_level_less_achievement_code_hydrates(): void
    {
        $login = Fixtures::data('badges')[0];
        self::assertIsArray($login);
        $levelLess = ['code' => 'ACH_FxGuidebook', 'name' => 'Gidsboek', 'achievement' => ['base' => 'ACH_FxGuidebook', 'level' => null]] + $login;
        $rows = [$login, $levelLess];
        $client = Furni::client('test-key', transport: new MockTransport(static fn() => MockResponse::envelope($rows, MockResponse::meta(['hotel' => 'nl', 'page' => ['count' => 2, 'limit' => 50, 'next_cursor' => null]]))));

        $page = $client->hotel(Hotel::NL)->badges()->page();

        $by = [];
        foreach ($page as $badge) {
            $by[$badge->code] = $badge;
        }
        self::assertSame(['ACH_Login', 1], [$by['ACH_Login1']->achievement?->base, $by['ACH_Login1']->achievement?->level]);
        self::assertSame(['ACH_FxGuidebook', null], [$by['ACH_FxGuidebook']->achievement?->base, $by['ACH_FxGuidebook']->achievement?->level], 'level unknown: null, never 0');
    }

    public function test_a_users_badge_with_a_level_less_achievement_code_hydrates(): void
    {
        $fixture = Fixtures::json('hotels.nl.users.hhnl-9f1c2a7e.badges.json');
        $body = $fixture['body'] ?? $fixture;
        self::assertIsArray($body);
        $data = $body['data'] ?? null;
        self::assertIsArray($data);
        $row = $data[0] ?? null;
        self::assertIsArray($row);
        $row['badge'] = ['kind' => 'badge', 'id' => 'ACH_FxGuidebook', 'name' => 'Gidsboek'];
        $row['achievement'] = ['base' => 'ACH_FxGuidebook', 'level' => null];
        $body['data'] = [$row];
        $client = Furni::client('test-key', transport: new MockTransport(static fn() => MockResponse::json(200, $body)));

        $page = $client->hotel(Hotel::NL)->users()->item('hhnl-9f1c2a7e')->badges()->page();

        $badge = $page->first();
        self::assertNotNull($badge);
        self::assertSame(['ACH_FxGuidebook', null], [$badge->achievement?->base, $badge->achievement?->level]);
    }
}
