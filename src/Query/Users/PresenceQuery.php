<?php

declare(strict_types=1);

namespace Furni\Query\Users;

use Furni\Data\Users\UserPresence;
use Furni\Query\Query;

/**
 * `->users()->item($id)->presence()`: online now, last seen online, current session. The cheap poll
 * target (no card). Cost 1.
 */
final class PresenceQuery extends Query
{
    /**
     * @throws \Furni\Exceptions\NotFoundException       when there is no such user
     * @throws \Furni\Exceptions\PrivateProfileException for a private user
     */
    public function get(): UserPresence
    {
        return ($this->executeOne(UserPresence::fromReader(...)) ?? throw new \LogicException('get() never returns null.'))[0];
    }
}
