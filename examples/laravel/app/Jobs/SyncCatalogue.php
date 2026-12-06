<?php

declare(strict_types=1);

namespace App\Jobs;

use Furni\Client;
use Furni\Profile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * A queued catalogue sync. A job may wait (for a rate-limit window, for a 503 to pass), so it
 * says so explicitly with the background profile; web requests keep the interactive default.
 */
class SyncCatalogue implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function handle(Client $furni): void
    {
        // The watermark comes from the API's own stamps, never from now(): a row can become
        // visible after its stamp, and the overlap the SDK subtracts is what catches it.
        $stored = Cache::get('furni.catalogue.watermark');
        $delta = $furni->withProfile(Profile::background())->furni()->watch(is_string($stored) ? $stored : null)->poll();

        foreach ($delta as $entry) {  // one walk at 500 per page, each item once
            // Upsert $entry->classname, $entry->name, $entry->line… into your own table here.
        }

        Cache::forever('furni.catalogue.watermark', $delta->watermark->toString());
        logger()->info("Furni catalogue sync: {$delta->count()} changed item(s).");
    }
}
