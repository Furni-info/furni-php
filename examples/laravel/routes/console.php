<?php

declare(strict_types=1);

use App\Jobs\WatchMarket;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new WatchMarket('nl'))->everyMinute()->withoutOverlapping();
