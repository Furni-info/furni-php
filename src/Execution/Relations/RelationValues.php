<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

use Furni\Execution\Envelope;
use Furni\Execution\ExecutionReport;
use Furni\Execution\Executor;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Results\ResultContext;

/**
 * How relation strategies read their responses into values: the `data` object, and the context a
 * relation value carries (the first page's meta and response, and its own request steps).
 *
 * @internal
 */
final class RelationValues
{
    public static function object(Envelope $e): Reader
    {
        return is_array($e->data) && ! array_is_list($e->data) ? Reader::of($e->data, 'data') : throw HydrationException::type('data', 'an object', $e->data);
    }

    /**
     * @param list<Envelope> $pages
     *
     * @return non-empty-list<Reader>
     */
    public static function objects(array $pages): array
    {
        $readers = array_map(self::object(...), $pages);

        return $readers === [] ? throw new \LogicException('A paged relation has at least one page.') : $readers;
    }

    /**
     * The context of a relation value: the first page's meta and response, and its own request(s).
     *
     * @param list<Envelope> $pages
     */
    public static function context(array $pages, string $operation): ResultContext
    {
        $first = $pages[0] ?? throw new \LogicException('A relation value has a response.');
        $steps = array_map(static fn(Envelope $e) => Executor::step($operation, $e->response), $pages);

        return new ResultContext($first->meta, $first->response, ExecutionReport::fromSteps($steps, 0.0, count(array_filter($steps, static fn($s): bool => $s->dispatched() > 0))));
    }

    /** An authoritative total from the first page, when it is a well-formed integer. */
    public static function count(Envelope $first, string $field): ?int
    {
        $data = $first->data;

        return is_array($data) && is_int($data[$field] ?? null) ? $data[$field] : null;
    }
}
