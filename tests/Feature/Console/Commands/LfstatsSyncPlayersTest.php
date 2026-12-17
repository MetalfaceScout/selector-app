<?php

namespace Tests\Feature\Console\Commands;

use App\Actions\Lfstats\FetchPlayerAverages;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LfstatsSyncPlayersTest extends TestCase
{
    public function test_downloads_the_player_list_and_reports_how_many_players_it_cached(): void
    {
        $payload = File::json(base_path('tests/Fixtures/lfstats/player-averages.json'));
        $payload['data'] = array_merge(...array_fill(0, 15, $payload['data']));
        Http::preventStrayRequests();
        Http::fake(['lfstats.com/api/players/averages*' => Http::response($payload)]);

        $this->artisan('app:lfstats-sync-players')
            ->expectsOutput('Cached 105 players from lfstats')
            ->assertSuccessful();

        $this->assertCount(105, Cache::get(FetchPlayerAverages::CACHE_KEY));
    }
}
