<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Lineup;
use App\Models\Player;
use App\Models\PlaySession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LineupControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->postJson(route('lineups.store'), ['gametype' => 'sm5-6v6', 'players' => []]);

        $response->assertUnauthorized();
        $this->assertDatabaseEmpty('lineups');
    }

    public function test_records_the_lineup_and_returns_the_new_history_with_201(): void
    {
        $user = User::factory()->create();
        $players = Player::factory()->for($user)->count(12)->create();

        $response = $this->actingAs($user)->postJson(route('lineups.store'), $this->fullLineup($players));

        $lineup = Lineup::sole();
        $response->assertCreated()
            ->assertJsonPath('session.games', 1)
            ->assertJsonPath('latest_lineup.id', $lineup->id)
            ->assertJsonPath("last_played.{$players[0]->id}", $lineup->id)
            ->assertJsonPath("last_played.{$players[11]->id}", $lineup->id)
            ->assertJsonPath("session_games.{$players[0]->id}", 1)
            ->assertJsonPath("session_games.{$players[11]->id}", 1)
            ->assertJsonPath("positions_played.{$players[3]->id}", ['scout' => 1]);
        $this->assertSame($user->id, $lineup->user_id);
        $this->assertSame('sm5-6v6', $lineup->gametype);
        $this->assertDatabaseCount('lineup_player', 12);
        $this->assertDatabaseHas('lineup_player', [
            'lineup_id' => $lineup->id,
            'player_id' => $players[3]->id,
            'team' => 'red',
            'slot' => 3,
            'position' => 'scout',
        ]);
        $this->assertDatabaseHas('lineup_player', [
            'lineup_id' => $lineup->id,
            'player_id' => $players[10]->id,
            'team' => 'blue',
            'slot' => 4,
            'position' => 'ammo',
        ]);
    }

    #[DataProvider('firstRunsOfTheDay')]
    public function test_the_first_run_starts_a_session_that_ends_at_the_next_4am_where_the_operator_is(string $localTime, string $localEnd): void
    {
        $this->travelTo(CarbonImmutable::parse($localTime, 'America/Denver')->utc());
        $user = User::factory()->create();
        $players = Player::factory()->for($user)->count(12)->create();

        $response = $this->actingAs($user)->postJson(route('lineups.store'), $this->fullLineup($players));

        $playSession = PlaySession::sole();
        $response->assertCreated()->assertJsonPath('session.id', $playSession->id);
        $this->assertTrue($playSession->user->is($user));
        $this->assertSame($playSession->id, Lineup::sole()->play_session_id);
        $this->assertTrue($playSession->ends_at->equalTo(CarbonImmutable::parse($localEnd, 'America/Denver')));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function firstRunsOfTheDay(): array
    {
        return [
            'evening' => ['2026-12-16 19:00', '2026-12-17 04:00'],
            'after midnight' => ['2026-12-17 01:30', '2026-12-17 04:00'],
            'at 4 a.m.' => ['2026-12-17 04:00', '2026-12-18 04:00'],
        ];
    }

    public function test_runs_join_the_session_until_4am_then_start_a_new_one(): void
    {
        $user = User::factory()->create();
        $players = Player::factory()->for($user)->count(12)->create();
        $lineup = $this->fullLineup($players);

        $this->travelTo(CarbonImmutable::parse('2026-12-16 19:00', 'America/Denver')->utc());
        $this->actingAs($user)->postJson(route('lineups.store'), $lineup)->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2026-12-17 01:30', 'America/Denver')->utc());
        $lateRun = $this->actingAs($user)->postJson(route('lineups.store'), $lineup);
        $this->travelTo(CarbonImmutable::parse('2026-12-17 04:00', 'America/Denver')->utc());
        $nextDaysRun = $this->actingAs($user)->postJson(route('lineups.store'), $lineup);

        $lateRun->assertCreated()
            ->assertJsonPath('session.games', 2)
            ->assertJsonPath("session_games.{$players[0]->id}", 2);
        $nextDaysRun->assertCreated()
            ->assertJsonPath('session.games', 1)
            ->assertJsonPath("session_games.{$players[0]->id}", 1);
        $this->assertDatabaseCount('play_sessions', 2);
    }

    public function test_records_5v5_positions_from_the_5v5_lineup(): void
    {
        $user = User::factory()->create();
        $players = Player::factory()->for($user)->count(10)->create();

        $response = $this->actingAs($user)->postJson(
            route('lineups.store'),
            $this->fullLineup($players, 'sm5-5v5', slotsPerTeam: 5),
        );

        $response->assertCreated();
        $this->assertDatabaseHas('lineup_player', ['player_id' => $players[3]->id, 'slot' => 3, 'position' => 'ammo']);
        $this->assertDatabaseHas('lineup_player', ['player_id' => $players[4]->id, 'slot' => 4, 'position' => 'medic']);
    }

    /**
     * @param  Closure(array<string, mixed>): array<string, mixed>  $breakLineup
     */
    #[DataProvider('invalidLineups')]
    public function test_rejects_an_invalid_lineup_with_422_and_saves_nothing(Closure $breakLineup, string $invalidField): void
    {
        $user = User::factory()->create();
        $players = Player::factory()->for($user)->count(12)->create();

        $response = $this->actingAs($user)->postJson(route('lineups.store'), $breakLineup($this->fullLineup($players)));

        $response->assertUnprocessable()->assertJsonValidationErrors([$invalidField]);
        $this->assertDatabaseEmpty('lineups');
        $this->assertDatabaseEmpty('lineup_player');
    }

    /**
     * @return array<string, array{Closure(array<string, mixed>): array<string, mixed>, string}>
     */
    public static function invalidLineups(): array
    {
        return [
            'unknown gametype' => [
                fn (array $lineup): array => [...$lineup, 'gametype' => 'sm5-9v9'],
                'gametype',
            ],
            'one slot empty' => [
                fn (array $lineup): array => [...$lineup, 'players' => array_slice($lineup['players'], 0, 11)],
                'players',
            ],
            'two players in one slot' => [
                function (array $lineup): array {
                    $lineup['players'][11]['slot'] = 0;

                    return $lineup;
                },
                'players.11.slot',
            ],
            'unknown team' => [
                function (array $lineup): array {
                    $lineup['players'][0]['team'] = 'green';

                    return $lineup;
                },
                'players.0.team',
            ],
            'same player twice' => [
                function (array $lineup): array {
                    $lineup['players'][11]['id'] = $lineup['players'][0]['id'];

                    return $lineup;
                },
                'players.11.id',
            ],
            'no time zone' => [
                fn (array $lineup): array => [...$lineup, 'timezone' => null],
                'timezone',
            ],
            'unknown time zone' => [
                fn (array $lineup): array => [...$lineup, 'timezone' => 'Mars/Olympus_Mons'],
                'timezone',
            ],
        ];
    }

    public function test_rejects_another_users_player_with_422(): void
    {
        $user = User::factory()->create();
        $players = Player::factory()->for($user)->count(11)->create();
        $players->push(Player::factory()->create());

        $response = $this->actingAs($user)->postJson(route('lineups.store'), $this->fullLineup($players));

        $response->assertUnprocessable()->assertJsonValidationErrors(['players.11.id']);
        $this->assertDatabaseEmpty('lineups');
    }

    public function test_rejects_a_deleted_player_with_422(): void
    {
        $user = User::factory()->create();
        $players = Player::factory()->for($user)->count(12)->create();
        $players[5]->delete();

        $response = $this->actingAs($user)->postJson(route('lineups.store'), $this->fullLineup($players));

        $response->assertUnprocessable()->assertJsonValidationErrors(['players.5.id']);
        $this->assertDatabaseEmpty('lineups');
    }

    public function test_undo_deletes_the_lineup_and_returns_the_history_before_it(): void
    {
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create();
        $earlierLineup = Lineup::factory()->for($user)->create();
        $earlierLineup->players()->attach($player, ['team' => 'red', 'slot' => 0, 'position' => 'commander']);
        $latestLineup = Lineup::factory()->for($user)->create();
        $latestLineup->players()->attach($player, ['team' => 'blue', 'slot' => 0, 'position' => 'commander']);

        $response = $this->actingAs($user)->deleteJson(route('lineups.destroy', $latestLineup));

        $response->assertOk()
            ->assertJsonPath('latest_lineup.id', $earlierLineup->id)
            ->assertJsonPath("last_played.{$player->id}", $earlierLineup->id);
        $this->assertModelMissing($latestLineup);
        $this->assertDatabaseMissing('lineup_player', ['lineup_id' => $latestLineup->id]);
    }

    public function test_undoing_the_only_run_leaves_no_history(): void
    {
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create();
        $lineup = Lineup::factory()->for($user)->create();
        $lineup->players()->attach($player, ['team' => 'red', 'slot' => 0, 'position' => 'commander']);

        $response = $this->actingAs($user)->deleteJson(route('lineups.destroy', $lineup));

        $response->assertOk()
            ->assertJsonPath('session.games', 0)
            ->assertJsonPath('latest_lineup', null)
            ->assertJsonPath('last_played', [])
            ->assertJsonPath('session_games', []);
    }

    public function test_forbids_undoing_another_users_lineup_with_403(): void
    {
        $user = User::factory()->create();
        $otherUsersLineup = Lineup::factory()->create();

        $response = $this->actingAs($user)->deleteJson(route('lineups.destroy', $otherUsersLineup));

        $response->assertForbidden();
        $this->assertModelExists($otherUsersLineup);
    }

    /**
     * Seat the players in order: red slots first, then blue.
     *
     * @param  Collection<int, Player>  $players
     * @return array{gametype: string, players: list<array{id: int, team: string, slot: int}>, timezone: string}
     */
    private function fullLineup(Collection $players, string $gametype = 'sm5-6v6', int $slotsPerTeam = 6): array
    {
        return [
            'gametype' => $gametype,
            'timezone' => 'America/Denver',
            'players' => $players->values()->map(fn (Player $player, int $index): array => [
                'id' => $player->id,
                'team' => $index < $slotsPerTeam ? 'red' : 'blue',
                'slot' => $index % $slotsPerTeam,
            ])->all(),
        ];
    }
}
