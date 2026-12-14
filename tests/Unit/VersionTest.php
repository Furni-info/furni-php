<?php

declare(strict_types=1);

namespace Furni\Tests\Unit;

use Furni\Version;
use PHPUnit\Framework\TestCase;

/** The version a client reports (its User-Agent) is the version the changelog says was released last. */
final class VersionTest extends TestCase
{
    public function test_the_sdk_version_is_the_latest_released_changelog_heading(): void
    {
        $changelog = (string) file_get_contents(dirname(__DIR__, 2).'/CHANGELOG.md');

        self::assertSame(1, preg_match('/^## \[?(\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?)\]?/m', $changelog, $m), 'the changelog has no released version heading');
        self::assertSame($m[1], Version::SDK, 'Version::SDK must be bumped with the release (it is sent in the User-Agent)');
    }
}
