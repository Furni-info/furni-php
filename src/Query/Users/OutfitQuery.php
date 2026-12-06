<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\Outfit;
use Furni\Query\Query;

/** `->users()->item($id)->outfit()`: the current figure, decoded and valued on the hotel. Cost 1. */
final class OutfitQuery extends Query
{
    /**
     * @throws \Furni\Exceptions\NotFoundException       when there is no such user
     * @throws \Furni\Exceptions\PrivateProfileException for a private user
     */
    public function get(): Outfit
    {
        return ($this->executeOne(Outfit::fromReader(...)) ?? throw new \LogicException('get() never returns null.'))[0];
    }
}
