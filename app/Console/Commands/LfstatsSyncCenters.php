<?php

namespace App\Console\Commands;

use App\Actions\Lfstats\FetchCenters;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:lfstats-sync-centers')]
#[Description('Fetch and update stored centers with Lfstats')]
class LfstatsSyncCenters extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(FetchCenters $fetchCenters): int
    {
        $count = $fetchCenters->handle();

        $this->info("Fetched {$count} from lfstats");

        return self::SUCCESS;
    }
}
