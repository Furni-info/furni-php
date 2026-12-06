<?php

declare(strict_types=1);

namespace Furni\Erasures;

use Furni\Hotel;

/** {@see ErasedSubjects::inMemory()}: add notices as you handle them. */
final class InMemoryErasedSubjects extends ErasedSubjects
{
    /** @var array<string, true> */
    private array $subjects = [];

    public function add(Hotel $hotel, string $habboId): self
    {
        $this->subjects[$hotel->value.'/'.$habboId] = true;

        return $this;
    }

    public function addNotice(ErasureNotice $notice): self
    {
        return $this->add($notice->hotel, $notice->habboId);
    }

    public function contains(Hotel $hotel, string $habboId): bool
    {
        return isset($this->subjects[$hotel->value.'/'.$habboId]);
    }
}
