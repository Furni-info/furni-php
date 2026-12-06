<?php

declare(strict_types=1);

namespace App\Jobs;

use Furni\Client;
use Furni\Hotel;
use Furni\Profile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * One market watch per hotel (guide 12): the scheduler runs this every minute, the cache holds the
 * hotel's price table, and controllers only read it. The lock keeps a slow run from doubling up,
 * across servers when the cache store is shared.
 */
class WatchMarket implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(private string $hotel) {}

    public function handle(Client $furni): void
    {
        Cache::lock("furni.market.watch.{$this->hotel}.lock", 120)->get(function () use ($furni): void {
            $key = "furni.market.watch.{$this->hotel}";
            $state = Cache::get($key, ['watermark' => null, 'heads' => [], 'polls' => 0]);
            $prices = $furni->withProfile(Profile::background())->hotel(Hotel::fromInput($this->hotel))->market()->prices();

            $delta = $prices->watch($state['watermark'])->poll();
            foreach ($delta as $row) {
                $state['heads'][$row->classname()] = $row->head;   // upsert: the overlap repeats rows
            }
            $state['watermark'] = $delta->watermark->toString();
            if (++$state['polls'] % 10 === 0) {                     // expiries never appear in a delta
                foreach ($prices->watch($delta->watermark)->expired() as $row) {
                    unset($state['heads'][$row->classname()]);
                }
            }
            Cache::forever($key, $state);
        });
    }
}
