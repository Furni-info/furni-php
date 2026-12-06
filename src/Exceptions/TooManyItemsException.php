<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 too-many-items: a composed room holds at most 2,000 floor items. */
final class TooManyItemsException extends UnprocessableException {}
