<?php

declare(strict_types=1);

namespace Furni\Tests\Unit;

use Furni\ApiKey;
use Furni\Exceptions\ConfigurationException;
use Furni\KeyExposure;
use PHPUnit\Framework\TestCase;

/** Key prefixes: sk_ secret, pk_ publishable, bare legacy; ft_ is a feed token, not a key. */
final class KeyExposureTest extends TestCase
{
    public function test_the_prefix_names_the_exposure(): void
    {
        self::assertSame(KeyExposure::Secret, ApiKey::from('sk_live_abc')->exposure);
        self::assertSame(KeyExposure::Publishable, ApiKey::from('pk_live_abc')->exposure);
        self::assertNull(ApiKey::from('0123456789abcdef')->exposure, 'a bare legacy token: the server holds its exposure');
    }

    public function test_a_feed_token_is_refused_as_an_api_key(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('feed token');
        ApiKey::from('ft_abc');
    }
}
