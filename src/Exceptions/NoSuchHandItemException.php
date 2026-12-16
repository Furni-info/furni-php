<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * 404 no-such-hand-item: a hand-item render for an id that is not in the hand-item reference
 * (`$client->handItems()`): the server holds no art and no name for it.
 *
 * @since 1.0.0-beta.4
 */
final class NoSuchHandItemException extends NotFoundException {}
