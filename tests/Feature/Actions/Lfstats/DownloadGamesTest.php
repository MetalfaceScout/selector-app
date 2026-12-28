<?php

namespace Tests\Feature\Actions\Lfstats;

use App\Actions\Lfstats\DownloadGames;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DownloadGamesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Sleep::fake();
        Http::preventStrayRequests();
    }

    public function test_saves_the_oldest_missing_games_and_carries_on_from_there_next_time(): void
    {
        $this->fakeLfstats();
        $downloadGames = app(DownloadGames::class);

        $first = $downloadGames->handle(limit: 2);
        $second = $downloadGames->handle(limit: 1);

        $this->assertSame(['listed' => 100, 'saved' => 2, 'failed' => []], $first);
        $this->assertSame(['listed' => 100, 'saved' => 1, 'failed' => []], $second);
        $this->assertSame(
            ['lfstats/games/4-2-1000.json', 'lfstats/games/4-2-1001.json', 'lfstats/games/4-2-1002.json'],
            Storage::disk('local')->files(DownloadGames::GAMES_DIRECTORY),
        );
        $this->assertSame('4-2-1000', Storage::disk('local')->json(DownloadGames::INDEX_PATH)[0]['slug']);
        $game = Storage::disk('local')->json('lfstats/games/4-2-1000.json');
        $this->assertSame('#abc', $game['teams'][0]['players'][0]['ipl_id']);
        $this->assertSame(0.811, $game['teams'][0]['players'][0]['accuracy'], 'Stats training does not use yet are kept.');
        Http::assertSentCount(5);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/games/4-2-1000/stats')
            && $request['include_mvp_components'] === 'true');
    }

    public function test_skips_a_malformed_game_and_tries_it_again_next_time(): void
    {
        $this->fakeLfstats(brokenSlugs: ['4-2-1000']);
        $downloadGames = app(DownloadGames::class);

        $result = $downloadGames->handle(limit: 2);
        $retried = $downloadGames->handle(limit: 1);

        $this->assertSame(['listed' => 100, 'saved' => 1, 'failed' => ['4-2-1000']], $result);
        $this->assertSame(['4-2-1000'], $retried['failed']);
        Storage::disk('local')->assertMissing('lfstats/games/4-2-1000.json');
    }

    public function test_stops_when_lfstats_keeps_failing(): void
    {
        Http::fake([
            'lfstats.com/api/games?*' => Http::response($this->gameList()),
            'lfstats.com/api/games/*' => Http::response(['error' => 'down'], 503),
        ]);

        try {
            app(DownloadGames::class)->handle();
            $this->fail('The download should have stopped.');
        } catch (RequestException) {
            // The list, then five games tried three times each.
            Http::assertSentCount(16);
        }
    }

    public function test_refuses_an_implausible_list_and_keeps_the_old_one(): void
    {
        Storage::disk('local')->put(DownloadGames::INDEX_PATH, '["old"]');
        Http::fake(['lfstats.com/api/games?*' => Http::response(['data' => []])]);

        $this->assertThrows(fn () => app(DownloadGames::class)->handle(), ValidationException::class);

        $this->assertSame('["old"]', Storage::disk('local')->get(DownloadGames::INDEX_PATH));
    }

    /**
     * @param  list<string>  $brokenSlugs
     */
    private function fakeLfstats(array $brokenSlugs = []): void
    {
        Http::fake([
            'lfstats.com/api/games?*' => Http::response($this->gameList()),
            'lfstats.com/api/games/*' => function (Request $request) use ($brokenSlugs) {
                $slug = explode('/', (string) parse_url($request->url(), PHP_URL_PATH))[3];

                return Http::response(in_array($slug, $brokenSlugs, true) ? ['game_slug' => $slug] : [
                    'game_slug' => $slug,
                    'teams' => [
                        ['name' => 'Red Team', 'result' => 'win', 'players' => [['ipl_id' => '#abc', 'callsign' => 'Ace', 'position' => 'scout', 'mvp' => 12.5, 'accuracy' => 0.811]]],
                        ['name' => 'Earth Team', 'result' => 'loss', 'players' => [['ipl_id' => null, 'callsign' => 'Guest', 'position' => 'medic', 'mvp' => 0]]],
                    ],
                ]);
            },
        ]);
    }

    /**
     * A hundred games, newest first, as lfstats lists them.
     *
     * @return array{data: list<array<string, string>>}
     */
    private function gameList(): array
    {
        return ['data' => array_map(fn (int $number): array => [
            'game_slug' => "4-2-{$number}",
            'center_slug' => '4-2',
            'timestamp' => '2026-01-01T12:'.sprintf('%02d:%02d', intdiv($number - 1000, 60), ($number - 1000) % 60).'.000Z',
        ], range(1099, 1000))];
    }
}
