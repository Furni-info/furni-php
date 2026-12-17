<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * 404 no-such-hand-item: a hand-item render for an id that is not in the hand-item reference
 * (`$client->handItems()`, ids 0–9999): the game's table and the texts do not name it. The avatar render
 * draws default art for such an id instead of failing.
 *
 * @since 1.0.0-beta.4
 */
final class NoSuchHandItemException extends NotFoundException {}
