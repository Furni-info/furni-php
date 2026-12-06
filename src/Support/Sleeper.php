<?php

declare(strict_types=1);

namespace Furni\Support;

/**
 * Blocks for a while. Every wait the SDK makes (retry back-off, `Retry-After`, budget pacing) goes
 * through this, so tests never really sleep ({@see \Furni\Testing\FakeSleeper}).
 */
interface Sleeper
{
    public function sleep(float $seconds): void;
}
