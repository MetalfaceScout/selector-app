<?php

namespace App\Console\Commands;

use App\Actions\Lfstats\DownloadGames;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\ValidationException;

#[Signature('app:lfstats-download-games {--limit= : Download at most this many games}')]
#[Description('Download the SM5 games we do not have yet from lfstats, one a second')]
class LfstatsDownloadGames extends Command
{
    private const int REPORT_EVERY = 100;

    /**
     * Execute the console command.
     */
    public function handle(DownloadGames $downloadGames): int
    {
        $limit = $this->option('limit');

        if ($limit !== null && ! ctype_digit($limit)) {
            $this->error('--limit must be a whole number.');

            return self::INVALID;
        }

        try {
            $result = $downloadGames->handle(
                $limit === null ? null : (int) $limit,
                function (int $done, int $total): void {
                    if ($done % self::REPORT_EVERY === 0) {
                        $this->line("{$done} of {$total}");
                    }
                },
            );
        } catch (ConnectionException|RequestException|ValidationException $exception) {
            $this->error("lfstats let us down: {$exception->getMessage()} Run this again later to carry on.");

            return self::FAILURE;
        }

        $this->info("Saved {$result['saved']} new games. lfstats lists {$result['listed']}.");

        if ($result['failed'] !== []) {
            $this->warn('Skipped '.count($result['failed']).' that could not be read: '.implode(', ', array_slice($result['failed'], 0, 10)));
        }

        return self::SUCCESS;
    }
}
