<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\VisualMeta;
use Furni\Data\Furni\VisualResult;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\ResultContext;

/**
 * `->furni()->item('rare_dragonlamp')->visual()`: render metadata (directions, states, semantic
 * states, transitions), hotel-independent; key required, cost 1. `->visual(61856)` describes that
 * revision. An item whose assets were never extracted answers `not_collected`
 * (`assets-not-extracted`): the result then has no `visual`, and `meta` says why.
 *
 * A registry operation (`furni.visual`).
 */
final class VisualQuery extends Query
{
    /**
     * @throws \Furni\Exceptions\NotFoundException when the item or that revision is not held
     */
    public function get(): VisualResult
    {
        $outcome = $this->execute(Terminal::Get);
        $context = new ResultContext($outcome->root->meta, $outcome->root->response, $outcome->report);
        $data = $outcome->root->data;
        if ($data === null || $data === []) {
            return new VisualResult(null, $context);
        }
        if (! is_array($data) || array_is_list($data)) {
            throw new UnexpectedResponseException('Expected an object in `data`.', $outcome->root->response);
        }
        try {
            return new VisualResult(VisualMeta::fromReader(Reader::of($data, 'data')), $context);
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $outcome->root->response, $e);
        }
    }
}
