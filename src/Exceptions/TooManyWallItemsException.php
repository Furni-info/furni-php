<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 too-many-wall-items: a composed room holds at most 500 wall items. */
final class TooManyWallItemsException extends UnprocessableException {}
