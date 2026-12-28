<?php

use App\Console\Commands\PredictorUpdate;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Mondays at 11:00 UTC, early morning in Utah and Colorado. The first run downloads every
 * game and takes hours, so the overlap lock lasts longer than that.
 */
Schedule::command(PredictorUpdate::class)
    ->weeklyOn(1, '11:00')
    ->withoutOverlapping(6 * 60)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/predictor.log'));
