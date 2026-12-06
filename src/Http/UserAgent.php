<?php

declare(strict_types=1);

namespace Furni\Http;

use Furni\Version;
use GuzzleHttp\ClientInterface;

/**
 * `User-Agent: [MyFansite/2.1 ]furni-php/<version> (php/<version>; guzzle/<major>)`.
 *
 * Naming your application is optional and polite: it lets Furni.info see who calls.
 *
 * @internal
 */
final class UserAgent
{
    public static function build(?string $appName = null): string
    {
        $sdk = sprintf('furni-php/%s (php/%s; guzzle/%d)', Version::SDK, PHP_VERSION, ClientInterface::MAJOR_VERSION);

        return $appName === null ? $sdk : "{$appName} {$sdk}";
    }
}
