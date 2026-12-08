<?php

namespace App\Console\Commands;

use App\Actions\Lfstats\FetchCenters;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:lfstats-sync-centers')]
#[Description('Syncronize stored centers with Lfstats')]
class LfstatsSyncCenters extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $fetcher = new FetchCenters();
        $fetcher->fetch();
    }
}
