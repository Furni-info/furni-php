<?php

declare(strict_types=1);

namespace Furni\Erasures;

use DateTimeImmutable;
use DateTimeInterface;
use Furni\Exceptions\Problem;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Execution\ResponseDecoder;
use Furni\Http\QueryString;
use Furni\Http\Request;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Runtime;
use Generator;

/**
 * `$client->erasures()`: erasure notices (`GET /v1/erasures`), oldest first. An app that
 * **stores** Furni.info data must delete what they list: the terms say poll at least daily and delete
 * within 7 days, by Habbo id. A 404 on `/users/{id}` is not an erasure notice. See
 * https://docs.furni.info/concepts/following-erasures. Opt-in:
 * nothing in the SDK reads them unless you call this. Cost 1 per page; a publishable or secret key.
 *
 * ```php
 * $result = $client->erasures()->sync(
 *     static fn(ErasureNotice $n) => $db->deleteHabbo($n->hotel, $n->habboId),   // your delete, idempotent
 *     ErasureCursor::fromString($store->load()),
 * );
 * $store->save((string) $result->cursor);
 * if ($result->gap) { … }   // see ErasureSyncResult::$gap
 * ```
 */
final class ErasuresQuery
{
    private ?DateTimeImmutable $since = null;

    /** @internal */
    public function __construct(private readonly Runtime $runtime) {}

    /** Notices issued at or after this time (inclusive); null: the whole retained list (13 months). */
    public function since(DateTimeInterface|string|null $since): static
    {
        $copy = clone $this;
        $copy->since = $since === null ? null : ($since instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($since) : new DateTimeImmutable($since));

        return $copy;
    }

    /**
     * One page.
     *
     * @param int|null    $limit  1–1000; omitted: the server's default (200)
     * @param string|null $cursor a page's `nextCursor`, unchanged
     *
     * @return array{notices: list<ErasureNotice>, nextCursor: ?string, oldestAvailable: ?DateTimeImmutable}
     *
     * @throws ErasureRetentionExceeded when the cursor is older than the server's retention
     */
    public function page(?int $limit = null, ?string $cursor = null): array
    {
        $query = array_filter([
            'since' => $this->since?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'limit' => $limit === null ? null : (string) max(1, min(1000, $limit)),
            'cursor' => $cursor,
        ], static fn(?string $v): bool => $v !== null);
        $qs = QueryString::build($query);
        $response = $this->runtime->send(new Request('GET', $this->runtime->config->baseUrl.'/erasures'.($qs === '' ? '' : '?'.$qs), operation: 'erasures.index'));
        if ($response->status === 410) {
            $json = json_decode($response->body, true);
            $problem = is_array($json) ? Problem::fromArray($json) : null;
            $oldest = $problem?->extensions['oldest_available'] ?? null;

            throw new ErasureRetentionExceeded(is_string($oldest) ? new DateTimeImmutable($oldest) : null);
        }
        $envelope = ResponseDecoder::envelope($response, $this->runtime->redactor);
        if (! is_array($envelope->data) || ! array_is_list($envelope->data)) {
            throw new UnexpectedResponseException('Expected a list of erasure notices in `data`.', $envelope->response);
        }
        try {
            $notices = Reader::of(['data' => $envelope->data])->listOf('data', ErasureNotice::fromReader(...));
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $envelope->response, $e);
        }

        return ['notices' => $notices, 'nextCursor' => $envelope->meta->page?->nextCursor, 'oldestAvailable' => $envelope->meta->coverage?->oldestAvailable];
    }

    /**
     * Every notice from `since()` on, lazily, a page of 1000 at a time.
     *
     * @return Generator<int, ErasureNotice>
     */
    public function stream(): Generator
    {
        $cursor = null;
        do {
            $page = $this->page(1000, $cursor);
            yield from $page['notices'];
            $cursor = $page['nextCursor'];
        } while ($cursor !== null && $page['notices'] !== []);
    }

    /**
     * Calls `$erase` once per notice not yet handled, oldest first, and moves the cursor on only
     * after it returns. At least once: if `$erase` throws, {@see ErasureSyncInterrupted} carries the
     * cursor after the last success (persist it) and your exception, and the next run starts again
     * at that notice, so `$erase` must be idempotent (deleting what is already gone is done). The
     * server's cursor never expires on its own, so a daily job resumes exactly.
     *
     * @throws ErasureSyncInterrupted when `$erase` throws
     *
     * @param callable(ErasureNotice): void $erase  your app's delete
     * @param ErasureCursor|null            $cursor the last run's cursor; null: from `since()` (or the oldest notice)
     * @param int|null                      $limit  notices per run, for a bounded job; null: all
     */
    public function sync(callable $erase, ?ErasureCursor $cursor = null, ?int $limit = null): ErasureSyncResult
    {
        $cursor ??= new ErasureCursor(null);
        $processed = 0;
        $oldest = null;
        while (true) {
            try {
                $page = $this->page(1000, $cursor->pageCursor);
            } catch (ErasureRetentionExceeded $e) {
                return new ErasureSyncResult($processed, $cursor, true, $e->oldestAvailable, false);
            }
            $oldest = $page['oldestAvailable'] ?? $oldest;
            $handled = $cursor->handled;
            foreach ($page['notices'] as $notice) {
                if (in_array($notice->id, $handled, true)) {
                    continue;
                }
                if ($limit !== null && $processed >= $limit) {
                    return new ErasureSyncResult($processed, $cursor, false, $oldest, true);
                }
                try {
                    $erase($notice);
                } catch (\Throwable $e) {
                    throw new ErasureSyncInterrupted($cursor, $processed, $e);
                }
                ++$processed;
                $handled[] = $notice->id;
                $cursor = new ErasureCursor($cursor->pageCursor, $handled);
            }
            $next = $page['nextCursor'];
            if ($next === null || $page['notices'] === []) {
                return new ErasureSyncResult($processed, $next === null ? $cursor : new ErasureCursor($next), false, $oldest, false);
            }
            $cursor = new ErasureCursor($next);
        }
    }
}
