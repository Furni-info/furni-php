<?php

declare(strict_types=1);

namespace Furni\Tests\Unit;

use Furni\Exceptions\ConfigurationException;
use Furni\Furni;
use Furni\Profile;
use Furni\Support\Deadline;
use Furni\Testing\FakeClock;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

final class ProfileTest extends TestCase
{
    public function test_interactive_is_the_default_even_under_cli(): void
    {
        self::assertSame('cli', PHP_SAPI, 'this test runs under the CLI SAPI');
        self::assertSame('interactive', Furni::client(transport: new MockTransport())->config()->profile->name);
    }

    public function test_auto_is_explicit_and_sapi_based(): void
    {
        self::assertSame('background', Profile::auto('cli')->name);
        self::assertSame('background', Profile::auto('phpdbg')->name);
        self::assertSame('interactive', Profile::auto('fpm-fcgi')->name);
        self::assertSame('interactive', Profile::auto('cli-server')->name, 'php -S serves web requests');
    }

    public function test_profiles_differ_only_in_waiting_tolerance(): void
    {
        $i = Profile::interactive();
        $b = Profile::background();

        self::assertSame([1, 1, 1.0, 0, 2.0, 10.0], [$i->transportRetries, $i->rateLimitRetries, $i->rateLimitMaxWait, $i->unavailableRetries, $i->pacingMaxWait, $i->wallBudget]);
        self::assertSame([3, 5, 60.0, 2, 300.0, null, null], [$b->transportRetries, $b->rateLimitRetries, $b->rateLimitMaxWait, $b->unavailableRetries, $b->unavailableMaxWait, $b->pacingMaxWait, $b->wallBudget]);
    }

    public function test_with_changes_only_what_is_given(): void
    {
        $tuned = Profile::interactive()->with(rateLimitMaxWait: 3.0, wallBudget: null, name: 'patient-page');

        self::assertSame(3.0, $tuned->rateLimitMaxWait);
        self::assertNull($tuned->wallBudget, 'null means unbounded');
        self::assertSame(2.0, $tuned->pacingMaxWait, 'unspecified values are kept');
        self::assertSame('patient-page', $tuned->name);
        self::assertSame(10.0, Profile::interactive()->wallBudget, 'profiles are immutable');
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->expectException(ConfigurationException::class);
        Profile::interactive()->with(transportRetries: -1);
    }

    public function test_deadlines(): void
    {
        $clock = new FakeClock();
        $deadline = Deadline::after($clock, 10.0);

        self::assertTrue($deadline->allows(9.95), 'a wait must leave room for the attempt after it');
        self::assertFalse($deadline->allows(9.96));
        self::assertSame(10.0, $deadline->budget());
        self::assertSame(3.0, $deadline->cap(3.0));
        self::assertSame(10.0, $deadline->cap(30.0));
        $clock->advance(4.0);
        self::assertSame(6.0, $deadline->remaining());
        $clock->advance(100.0);
        self::assertSame(0.0, $deadline->remaining());
        self::assertTrue($deadline->isExhausted());

        self::assertTrue(Deadline::after($clock, null)->isUnbounded());
        self::assertTrue(Deadline::none($clock)->allows(1e9));
    }
}
