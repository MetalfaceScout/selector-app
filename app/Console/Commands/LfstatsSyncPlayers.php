<?php

namespace App\Console\Commands;

use App\Actions\Lfstats\FetchPlayerAverages;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:lfstats-sync-players')]
#[Description('Download the lfstats player list that player search uses')]
class LfstatsSyncPlayers extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(FetchPlayerAverages $fetchPlayerAverages): int
    {
        $count = count($fetchPlayerAverages->handle());

        $this->info("Cached {$count} players from lfstats");

        return self::SUCCESS;
    }
}
