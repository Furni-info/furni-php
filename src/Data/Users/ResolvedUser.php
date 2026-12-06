<?php

declare(strict_types=1);

namespace Furni\Data\Users;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * A current name resolved to its user (`/users/resolve?name=`): the canonical reference and the
 * basic card. Answers for private profiles too, as Habbo's own lookup does.
 *
 * A name Furni.info did not hold is looked up live at Habbo: `answeredLive()` is then true, the
 * request cost more (`execution()->cost`) and one unit of the `upstream` budget was spent.
 */
final readonly class ResolvedUser extends Result
{
    public function __construct(
        public Ref $ref,
        public UserCard $card,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(Ref::fromReader($r->object('ref')), UserCard::fromReader($r->object('card')), $context);
    }

    public function habboId(): string
    {
        return $this->ref->id;
    }
}
