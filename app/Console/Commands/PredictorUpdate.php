<?php

namespace App\Console\Commands;

use App\Actions\Lfstats\DownloadGames;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * Training runs in Node because it must rate players with the same TypeScript the board uses.
 * The script replaces the model only when the new one passes its test.
 */
#[Signature('app:predictor-update {--skip-download : Train on the games already downloaded}')]
#[Description('Download new lfstats games and retrain the win predictor')]
class PredictorUpdate extends Command
{
    public const string MODEL_PATH = 'predictor/model.json';

    private const string TRAINING_SCRIPT = 'resources/js/predictor/train.ts';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->option('skip-download') && $this->call('app:lfstats-download-games') !== self::SUCCESS) {
            $this->error('The model was not retrained.');

            return self::FAILURE;
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname(self::MODEL_PATH));

        $training = Process::timeout(600)->run([
            'node',
            base_path(self::TRAINING_SCRIPT),
            $disk->path(DownloadGames::INDEX_PATH),
            $disk->path(DownloadGames::GAMES_DIRECTORY),
            $disk->path(self::MODEL_PATH),
        ]);

        $this->line($training->output());

        if ($training->failed()) {
            $this->error("Training failed, so the model was left alone.\n{$training->errorOutput()}");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
