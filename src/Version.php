<?php

declare(strict_types=1);

namespace Furni;

final class Version
{
    /** The SDK version. The release check keeps it in sync with the git tag. */
    public const SDK = '1.0.0-beta.4';

    private function __construct() {}
}
