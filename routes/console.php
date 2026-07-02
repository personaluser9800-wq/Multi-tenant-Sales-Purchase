<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

if (config('procurement-sources.scheduler.enabled', true)) {
    Schedule::command('procurement:scrape')
        ->timezone((string) config('app.timezone'))
        ->dailyAt((string) config('procurement-sources.scheduler.time', '02:15'))
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/procurement-scrape.log'));
}
