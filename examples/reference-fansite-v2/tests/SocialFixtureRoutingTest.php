<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\PrivateProfileException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Profile;
use Furni\Testing\UserFixtures;
use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/**
 * Fixture mode's Habbos, groups and rooms: the site's sample API hands them to the SDK's
 * UserFixtures, and answers "unavailable" (never NL's Habbos under another hotel's name) elsewhere.
 */
final class SocialFixtureRoutingTest extends TestCase
{
    private static function client(): Client
    {
        $noRetries = Profile::interactive()->with(transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);

        return Furni::client('fixture-mode', transport: FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json'), profile: $noRetries);
    }

    /** The name UserFixtures answers with a live lookup, read from the fixture rather than repeated here. */
    private static function liveName(): string
    {
        $body = json_decode(UserFixtures::resolveLive()->body, true);
        self::assertIsArray($body);
        self::assertIsArray($body['data'] ?? null);
        self::assertIsArray($body['data']['card'] ?? null);
        $name = $body['data']['card']['name'] ?? null;
        self::assertIsString($name);

        return $name;
    }

    public function test_nl_answers_come_from_the_sdk_fixtures(): void
    {
        $nl = self::client()->hotel(Hotel::NL);

        self::assertSame(UserFixtures::PUBLIC, $nl->users()->item(UserFixtures::PUBLIC)->get()->habboId());
        self::assertTrue($nl->users()->item(UserFixtures::PRIVATE)->get()->isPrivate());
        self::assertTrue($nl->users()->resolve(self::liveName())->answeredLive(), 'a name not held is looked up live');
        self::assertSame(UserFixtures::GROUP, $nl->groups()->get(UserFixtures::GROUP)->groupId());
        self::assertSame(UserFixtures::ROOM, $nl->rooms()->get(UserFixtures::ROOM)->roomId());
        self::assertCount(4, $nl->users()->search('tallow')->list(), 'searches too (S6)');
        self::assertCount(2, $nl->groups()->search('guild')->list());
    }

    public function test_a_private_profiles_subresources_are_refused(): void
    {
        $this->expectException(PrivateProfileException::class);

        self::client()->hotel(Hotel::NL)->users()->item(UserFixtures::PRIVATE)->friends()->page();
    }

    public function test_not_collected_and_not_found_are_the_apis_answers(): void
    {
        $nl = self::client()->hotel(Hotel::NL);
        try {
            $nl->users()->item(UserFixtures::UNCOLLECTED)->rooms()->page();
            self::fail('rooms are not collected');
        } catch (DataUnavailableException $e) {
            self::assertSame('rooms-not-collected', $e->availability()?->reason);
        }

        $this->expectException(NotFoundException::class);
        $nl->rooms()->get(UserFixtures::LOST_ROOM);
    }

    /** @return iterable<string, array{\Closure(Client): mixed}> */
    public static function withoutSamples(): iterable
    {
        yield 'a profile on DE' => [static fn(Client $c): mixed => $c->hotel(Hotel::DE)->users()->item(UserFixtures::PUBLIC)->get()];
        yield 'a resolve on COM' => [static fn(Client $c): mixed => $c->hotel(Hotel::COM)->users()->resolve(self::liveName())];
        yield 'a group on FI' => [static fn(Client $c): mixed => $c->hotel(Hotel::FI)->groups()->get(UserFixtures::GROUP)];
        yield 'a room on FR' => [static fn(Client $c): mixed => $c->hotel(Hotel::FR)->rooms()->get(UserFixtures::ROOM)];
        yield 'a search on DE' => [static fn(Client $c): mixed => $c->hotel(Hotel::DE)->users()->search('tallow')->list()];
        // On NL, what exists in the samples but has no sample of its own is unavailable, never a 404.
        yield 'a sample Habbo’s part without a sample' => [static fn(Client $c): mixed => $c->hotel(Hotel::NL)->users()->item(UserFixtures::UNCOLLECTED)->outfit()->get()];
        yield 'a sample group’s details without a sample' => [static fn(Client $c): mixed => $c->hotel(Hotel::NL)->groups()->get(UserFixtures::PARTIAL_GROUP)];
        yield 'a sample room’s ratings without a sample' => [static fn(Client $c): mixed => $c->hotel(Hotel::NL)->rooms()->item(UserFixtures::ROOM_UNDISCOVERED_GROUP)->ratings()->page()];
    }

    /** @param \Closure(Client): mixed $call */
    #[\PHPUnit\Framework\Attributes\DataProvider('withoutSamples')]
    public function test_what_has_no_sample_is_unavailable_never_someone_elses_data(\Closure $call): void
    {
        $this->expectException(TemporarilyUnavailableException::class);

        $call(self::client());
    }
}
