<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Users;

use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Exceptions\DataUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/**
 * `online` and the online-derived fields can be null, meaning online
 * presence could not be determined (a private profile, or a public status not confirmed for 24 h).
 * Null is unknown, never offline: the SDK keeps it null and never turns it into `false`.
 */
final class OnlineUnknownTest extends TestCase
{
    public function test_a_card_whose_online_status_is_unknown(): void
    {
        $nl = Furni::client('test-key', transport: UserFixtures::transport())->hotel(Hotel::NL);

        $card = $nl->users()->item(UserFixtures::ONLINE_UNKNOWN)->get()->card;
        self::assertNull($card->online, 'unknown, never false');
        self::assertSame([null, null], [$card->observations->lastSeenOnlineAt, $card->observations->activityClass]);

        $private = $nl->users()->item(UserFixtures::PRIVATE)->get()->card;
        self::assertSame([null, null, null], [$private->online, $private->observations->lastSeenOnlineAt, $private->observations->activityClass], 'a private profile never reveals its online status');

        $public = $nl->users()->item(UserFixtures::PUBLIC)->get()->card;
        self::assertIsBool($public->online, 'a known status stays a bool');
    }

    public function test_a_presence_answer_whose_online_is_null_stays_null(): void
    {
        $client = Furni::client('test-key', transport: new MockTransport(static fn() => UserFixtures::presenceOnlineNull()));
        $presence = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->presence()->get();

        self::assertNull($presence->online, 'unknown, never false');
        self::assertSame([null, null], [$presence->lastSeenOnlineAt, $presence->sessionStartedAt]);

        $known = Furni::client('test-key', transport: new MockTransport(static fn() => UserFixtures::presence()))->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->presence()->get();
        self::assertTrue($known->online);
    }

    public function test_presence_and_sessions_are_not_collected_while_public_status_is_unconfirmed(): void
    {
        $user = Furni::client('test-key', transport: UserFixtures::transport())->hotel(Hotel::NL)->users()->item(UserFixtures::ONLINE_UNKNOWN);

        foreach (['presence' => static fn() => $user->presence()->get(), 'sessions' => static fn() => $user->sessions()->page()] as $what => $call) {
            try {
                $call();
                self::fail("{$what}: not served while the public status is unconfirmed");
            } catch (DataUnavailableException $e) {
                self::assertSame([AvailabilityState::NotCollected, AvailabilityReason::PublicStatusUnconfirmed], [$e->availability()?->state, $e->availability()?->reasonCode], $what);
            }
        }
    }

    public function test_a_private_card_is_habbos_reduced_card(): void
    {
        $profile = Furni::client('test-key', transport: UserFixtures::transport())->hotel(Hotel::NL)->users()->item(UserFixtures::PRIVATE)->get();

        self::assertTrue($profile->isPrivate());
        self::assertSame(['Example-Hollowquiet', null, null], [$profile->card->name, $profile->card->online, $profile->card->gender]);
        self::assertSame(['ACH_Login100'], array_map(static fn($b): string => $b->id, $profile->selectedBadges ?? []), 'selected badges are on the reduced card');
        self::assertSame([null, null, null], [$profile->progression, $profile->counts, $profile->collected]);
    }

    public function test_a_list_row_whose_online_status_is_unknown(): void
    {
        $body = json_decode(UserFixtures::friends()->body, true);
        self::assertIsArray($body);
        $rows = $body['data'] ?? null;
        self::assertIsArray($rows);
        $first = $rows[0] ?? null;
        self::assertIsArray($first);
        self::assertIsArray($first['user'] ?? null);
        $first['user']['online'] = null;   // a private friend
        $rows[0] = $first;
        $body['data'] = $rows;
        $client = Furni::client('test-key', transport: new MockTransport(static fn() => MockResponse::json(200, $body)));

        $rows = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->friends()->page()->toArray();

        self::assertNull($rows[0]->user->online);
        self::assertTrue($rows[1]->user->online);
    }
}
