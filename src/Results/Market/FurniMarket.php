<?php

declare(strict_types=1);

namespace Furni\Results\Market;

use ArrayIterator;
use Countable;
use Furni\Data\Market\PriceHead;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;
use IteratorAggregate;
use Traversable;

/**
 * One item's price heads across hotels (`/furni/{cn}/market`): one head per hotel on which the
 * item has ever had one, whatever its state, in hotel order. A hotel where it never had one is
 * absent ({@see on()} returns null), never a head of nulls.
 *
 * The same item can be `Priced` on one hotel and `Expired` on another, and credits are only
 * comparable within one hotel's economy. A `known_empty` answer (`item-never-priced`: no head on
 * any requested hotel) has no heads.
 *
 * @implements IteratorAggregate<int, PriceHead>
 */
final readonly class FurniMarket extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<PriceHead>         $hotels
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public Ref $furni,
        public array $hotels,
        private array $raw,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(Ref::fromReader($r->object('furni')), $r->listOf('hotels', PriceHead::fromReader(...)), $r->data(), $context);
    }

    /** The head on one hotel, or null when the item has never had one there. */
    public function on(Hotel $hotel): ?PriceHead
    {
        foreach ($this->hotels as $head) {
            if ($head->hotel === $hotel) {
                return $head;
            }
        }

        return null;
    }

    /**
     * One hotel's head, or null when the item was never priced there.
     *
     * - Without `$hotel`: the hotel this answer was filtered to (a hotel context's `get()`, or
     *   `with(FurniData::Market)`).
     * - With `$hotel`: that hotel's head, from an answer covering every hotel or filtered to it.
     *
     * @throws \LogicException when no hotel is given and the answer covers every hotel, or when the
     *                         hotel given is not the one the answer was filtered to (its head was
     *                         never fetched, so null would be a false "never priced")
     */
    public function head(?Hotel $hotel = null): ?PriceHead
    {
        $filtered = $this->meta()->hotel;
        if ($hotel === null) {
            $hotel = $filtered ?? throw new \LogicException(sprintf(
                'head() needs a hotel here: this market answer for "%s" covers every hotel (it was fetched without a hotel context). Pass one, head(Hotel::NL), or read on(Hotel::NL).',
                $this->classname(),
            ));
        } elseif ($filtered !== null && $filtered !== $hotel) {
            throw new \LogicException(sprintf(
                'head(Hotel::%s) on a market answer for "%s" filtered to %s: that hotel\'s head was not fetched. Ask %s\'s context, or fetch every hotel from the client.',
                $hotel->name,
                $this->classname(),
                $filtered->value,
                $hotel->value,
            ));
        }

        return $this->on($hotel);
    }

    public function classname(): string
    {
        return $this->furni->id;
    }

    public function isEmpty(): bool
    {
        return $this->hotels === [];
    }

    /** @return Traversable<int, PriceHead> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->hotels);
    }

    public function count(): int
    {
        return count($this->hotels);
    }

    /** @return array<array-key, mixed> `data` exactly as received */
    public function raw(): array
    {
        return $this->raw;
    }
}
