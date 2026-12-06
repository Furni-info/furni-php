<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use LogicException;

/**
 * The relation cannot exist for this entity according to the contract (for example clothing
 * details on a furni that is not clothing). No request was made to find that out.
 */
final class RelationNotApplicableException extends LogicException implements FurniException {}
