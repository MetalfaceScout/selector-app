<?php

namespace Tests\Feature\Actions\Lfstats;

use App\Actions\Lfstats\FetchPlayerAverages;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FetchPlayerAveragesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_keeps_what_search_needs_and_caches_it_for_a_day(): void
    {
        Http::fake(['lfstats.com/api/players/averages*' => Http::response($this->payload())]);

        $players = app(FetchPlayerAverages::class)->handle();

        $this->assertCount(107, $players);
        $this->assertSame([
            'ipl_id' => '#M1rageB',
            'codename' => 'MIRAGE',
            'avg_mvp' => 14.556246031746033,
            'games_played' => 126,
        ], $players[2]);
        $this->assertSame($players, Cache::get(FetchPlayerAverages::CACHE_KEY));
        $this->travel(25)->hours();
        $this->assertNull(Cache::get(FetchPlayerAverages::CACHE_KEY));
    }

    public function test_leaves_out_a_player_with_a_blank_callsign_instead_of_failing(): void
    {
        $payload = $this->payload();
        $payload['data'][0]['player_name'] = ' ';
        Http::fake(['lfstats.com/api/players/averages*' => Http::response($payload)]);

        $players = app(FetchPlayerAverages::class)->handle();

        $this->assertCount(106, $players);
        $this->assertNotContains('#Wyv3rn1', array_column($players, 'ipl_id'));
    }

    public function test_a_successful_download_ends_the_wait_after_a_failure(): void
    {
        Cache::put(FetchPlayerAverages::UNAVAILABLE_KEY, true, now()->addMinutes(5));
        Http::fake(['lfstats.com/api/players/averages*' => Http::response($this->payload())]);

        app(FetchPlayerAverages::class)->handle();

        $this->assertFalse(Cache::has(FetchPlayerAverages::UNAVAILABLE_KEY));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('implausiblePayloads')]
    public function test_rejects_an_implausible_response_and_caches_nothing(array $payload): void
    {
        Http::fake(['lfstats.com/api/players/averages*' => Http::response($payload)]);

        $this->assertThrows(fn () => app(FetchPlayerAverages::class)->handle(), ValidationException::class);

        $this->assertFalse(Cache::has(FetchPlayerAverages::CACHE_KEY));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function implausiblePayloads(): array
    {
        $player = [
            'player_IPL_ID' => '#Wyv3rn1',
            'player_name' => 'Wyvern',
            'avg_avg_mvp' => 18.66,
            'games_played' => 1780,
        ];

        return [
            'no data key' => [['players' => array_fill(0, 100, $player)]],
            'fewer than a hundred players' => [['data' => array_fill(0, 99, $player)]],
            'IPL id without #' => [['data' => array_fill(0, 100, [...$player, 'player_IPL_ID' => 'Wyv3rn1'])]],
            'games played missing' => [['data' => array_fill(0, 100, ['player_IPL_ID' => '#Wyv3rn1', 'player_name' => 'Wyvern', 'avg_avg_mvp' => 18.66])]],
            'MVP is not a number' => [['data' => array_fill(0, 100, [...$player, 'avg_avg_mvp' => 'high'])]],
        ];
    }

    public function test_throws_and_caches_nothing_when_lfstats_returns_500(): void
    {
        Http::fake(['lfstats.com/api/players/averages*' => Http::response(['error' => 'Internal error'], 500)]);

        $this->assertThrows(fn () => app(FetchPlayerAverages::class)->handle(), RequestException::class);

        $this->assertFalse(Cache::has(FetchPlayerAverages::CACHE_KEY));
    }

    /**
     * The seven players in the fixture, then a hundred more, as lfstats lists about 1,300.
     *
     * @return array{data: list<array<string, mixed>>}
     */
    private function payload(): array
    {
        $payload = File::json(base_path('tests/Fixtures/lfstats/player-averages.json'));

        foreach (range(1, 100) as $number) {
            $payload['data'][] = [
                ...$payload['data'][0],
                'player_IPL_ID' => sprintf('#Fill%03d', $number),
                'player_name' => sprintf('Filler %03d', $number),
            ];
        }

        return $payload;
    }
}
