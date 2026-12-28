<?php

namespace Tests\Feature\Console\Commands;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class PredictorUpdateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Sleep::fake();
        Http::preventStrayRequests();
        Process::preventStrayProcesses();
    }

    public function test_trains_on_the_downloaded_games_and_shows_the_report(): void
    {
        Process::fake(['*' => Process::result('Saved the new model.')]);

        $this->artisan('app:predictor-update --skip-download')
            ->expectsOutputToContain('Saved the new model.')
            ->assertSuccessful();

        Process::assertRan(fn ($process): bool => $process->command === [
            'node',
            base_path('resources/js/predictor/train.ts'),
            Storage::disk('local')->path('lfstats/games.json'),
            Storage::disk('local')->path('lfstats/games'),
            Storage::disk('local')->path('predictor/model.json'),
        ]);
    }

    public function test_does_not_train_when_the_download_fails(): void
    {
        Process::fake();
        Http::fake(['lfstats.com/*' => Http::response(['error' => 'down'], 503)]);

        $this->artisan('app:predictor-update')
            ->expectsOutputToContain('The model was not retrained.')
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_reports_failed_training(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'node broke', exitCode: 1)]);

        $this->artisan('app:predictor-update --skip-download')
            ->expectsOutputToContain('node broke')
            ->assertFailed();
    }
}
