<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('seo:sync-all')
    ->everySixHours()
    ->withoutOverlapping()
    ->when(fn () => (bool) env('SEO_SYNC_CRON_ENABLED', true));
