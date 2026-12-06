<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\TransportException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/**
 * Snippets of guides 1 and 7 that no executed example covers, executed: the application's product
 * token and the per-call profile without retries.
 */
final class GuideSnippetsTest extends TestCase
{
    public function test_the_app_name_goes_in_front_of_the_sdk_token(): void
    {
        $transport = UserFixtures::transport();
        Furni::client('test-key', appName: 'MyFansite/2.1', transport: $transport)->hotel(Hotel::NL)->achievements()->first();

        self::assertStringStartsWith('MyFansite/2.1 furni-php/', (string) $transport->lastRequest()?->headers->get('User-Agent'));

        $this->expectException(ConfigurationException::class);
        Furni::client('test-key', appName: 'My Fansite');
    }

    public function test_retries_off_for_one_call_only(): void
    {
        $transport = new MockTransport(UserFixtures::transport()->send(...));
        $clock = new FakeClock();
        $client = Furni::client('test-key', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock));
        $noRetries = Profile::interactive()->with(transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);

        $transport->push(MockResponse::noResponse());
        try {
            $client->withProfile($noRetries)->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->friends()->page();
            self::fail('no response');
        } catch (TransportException) {
            self::assertSame(1, $transport->sentCount(), 'one attempt');
        }

        $transport->push(MockResponse::noResponse());
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get();
        self::assertSame(3, $transport->sentCount(), 'the default profile still retries: a failure, then the answer');
    }
}
