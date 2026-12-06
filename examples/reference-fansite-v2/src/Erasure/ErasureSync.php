<?php

declare(strict_types=1);

namespace FurniClubV2\Erasure;

use Furni\Client;
use Furni\Erasures\ErasureCursor;
use Furni\Erasures\ErasureNotice;
use Furni\Erasures\ErasureSyncInterrupted;

/**
 * One run of the erasure job: ask for the notices since the saved cursor, and for each one record the
 * Habbo as erased and purge what this site keeps about them. The callback is idempotent (a notice
 * delivered twice changes nothing), the cursor moves on only after each success and is saved even when
 * the run is interrupted, and a gap (a cursor older than the server keeps) clears every cached answer
 * about people and resyncs from the oldest retained notice.
 */
final class ErasureSync
{
    public function __construct(private readonly ErasureStore $store, private readonly Purge $purge) {}

    /**
     * @return array{status: 'ok'|'gap'|'interrupted', processed: int, purged: array{cache: int, log: int}, error: ?string}
     */
    public function run(Client $client): array
    {
        $purged = ['cache' => 0, 'log' => 0];
        $erase = function (ErasureNotice $notice) use (&$purged): void {
            Purge::assertUsableId($notice->habboId);
            $this->store->add($notice->hotel, $notice->habboId);
            $removed = $this->purge->forId($notice->habboId);
            $purged['cache'] += $removed['cache'];
            $purged['log'] += $removed['log'];
        };

        $cursor = ErasureCursor::fromString($this->store->cursor());
        $processed = 0;
        try {
            $result = $client->erasures()->sync($erase, $cursor);
            $processed = $result->processed;
            $status = 'ok';
            if ($result->gap) {
                // Notices may have been missed: nothing cached about a person can be trusted, so none is kept.
                $purged['cache'] += $this->purge->clearPeople();
                $again = $client->erasures()->since($result->resyncFrom())->sync($erase);
                $processed += $again->processed;
                $result = $again;
                $status = 'gap';
            }
            $this->store->saveCursor((string) $result->cursor);
            $this->store->recordRun($processed, $status);

            return ['status' => $status, 'processed' => $processed, 'purged' => $purged, 'error' => null];
        } catch (ErasureSyncInterrupted $e) {
            $this->store->saveCursor((string) $e->cursor);
            $this->store->recordRun($e->processed, 'interrupted');

            return ['status' => 'interrupted', 'processed' => $e->processed, 'purged' => $purged, 'error' => $e->getPrevious()?->getMessage()];
        }
    }
}
