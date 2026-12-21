<?php

namespace Tests\Feature\Http\Controllers;

use App\MatchmakeMode;
use App\Models\Center;
use App\Models\Lineup;
use App\Models\Player;
use App\Models\PlayerPosition;
use App\Models\PlaySession;
use App\Models\User;
use App\Position;
use App\PositionLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SelectorControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_redirects_to_login(): void
    {
        $response = $this->get(route('selector'));

        $response->assertRedirectToRoute('login');
    }

    public function test_renders_only_the_signed_in_users_players_and_gametype(): void
    {
        $user = User::factory()->create(['gametype' => 'sm5-5v5']);
        $player = Player::factory()->for($user)->create(['codename' => 'Ace']);
        PlayerPosition::factory()->for($player)->create(['position' => Position::Scout, 'avg_mvp' => 12.5]);
        Player::factory()->create();

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('selector')
            ->where('gametype', 'sm5-5v5')
            ->has('players', 1)
            ->where('players.0.codename', 'Ace')
            ->where('players.0.positions.0.position', 'scout')
            ->where('players.0.positions.0.avg_mvp', 12.5)
        );
    }

    public function test_shows_who_each_player_is_match_locked_with(): void
    {
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create();
        $partner = Player::factory()->for($user)->create();
        $unlocked = Player::factory()->for($user)->create();
        $player->lockMatchWith($partner, PositionLock::Commander);

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('players.0.match_lock', ['partner_id' => $partner->id, 'modifier' => 'commander'])
            ->where('players.1.match_lock', ['partner_id' => $player->id, 'modifier' => 'commander'])
            ->where('players.2.id', $unlocked->id)
            ->where('players.2.match_lock', null)
        );
    }

    public function test_includes_the_users_main_center(): void
    {
        $center = Center::factory()->create();
        $user = User::factory()->create(['center_id' => $center->id]);

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mainCenterId', $center->id)
        );
    }

    public function test_includes_the_users_matchmaker(): void
    {
        $user = User::factory()->create(['matchmake_mode' => MatchmakeMode::TeamTotals]);

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('matchmakeMode', 'team-totals')
        );
    }

    public function test_lists_centers_in_the_order_lfstats_sent_them(): void
    {
        $user = User::factory()->create();
        Center::factory()->create(['pretty_name' => 'St George Laser Tag', 'short_name' => 'STG']);
        Center::factory()->create(['pretty_name' => 'Leeds', 'short_name' => null]);

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('centers', 2)
            ->where('centers.0.pretty_name', 'St George Laser Tag')
            ->where('centers.1.pretty_name', 'Leeds')
            ->where('centers.1.short_name', null)
        );
    }

    public function test_includes_the_current_session_its_latest_run_and_each_players_games(): void
    {
        $user = User::factory()->create();
        $playedTwice = Player::factory()->for($user)->create();
        $playedOnce = Player::factory()->for($user)->create();
        Player::factory()->for($user)->create();
        $firstLineup = Lineup::factory()->for($user)->create();
        $firstLineup->players()->attach($playedTwice, ['team' => 'red', 'slot' => 0, 'position' => 'commander']);
        $firstLineup->players()->attach($playedOnce, ['team' => 'blue', 'slot' => 0, 'position' => 'commander']);
        $secondLineup = Lineup::factory()->for($user)->create();
        $secondLineup->players()->attach($playedTwice, ['team' => 'blue', 'slot' => 1, 'position' => 'heavy']);

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('history.session.id', $secondLineup->play_session_id)
            ->where('history.session.games', 2)
            ->where('history.latest_lineup.id', $secondLineup->id)
            ->where('history.last_played', [
                $playedTwice->id => $secondLineup->id,
                $playedOnce->id => $firstLineup->id,
            ])
            ->where('history.session_games', [
                $playedTwice->id => 2,
                $playedOnce->id => 1,
            ])
        );
    }

    public function test_counts_each_players_games_at_each_position_in_every_session(): void
    {
        $user = User::factory()->create();
        $regular = Player::factory()->for($user)->create();
        Player::factory()->for($user)->create();
        $deletedPlayer = Player::factory()->for($user)->create();
        $lastWeek = Lineup::factory()->for($user)->for(PlaySession::factory()->for($user)->ended())->create();
        $lastWeek->players()->attach($regular, ['team' => 'red', 'slot' => 0, 'position' => 'commander']);
        $lastWeek->players()->attach($deletedPlayer, ['team' => 'blue', 'slot' => 0, 'position' => 'commander']);
        $firstGame = Lineup::factory()->for($user)->create();
        $firstGame->players()->attach($regular, ['team' => 'blue', 'slot' => 0, 'position' => 'commander']);
        $secondGame = Lineup::factory()->for($user)->create();
        $secondGame->players()->attach($regular, ['team' => 'red', 'slot' => 2, 'position' => 'scout']);
        $deletedPlayer->delete();

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('history.positions_played', [
                $regular->id => ['commander' => 2, 'scout' => 1],
            ])
        );
    }

    public function test_runs_from_an_ended_session_count_only_toward_positions_played(): void
    {
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create();
        $endedSession = PlaySession::factory()->for($user)->ended()->create();
        $earlierLineup = Lineup::factory()->for($user)->for($endedSession)->create();
        $earlierLineup->players()->attach($player, ['team' => 'red', 'slot' => 0, 'position' => 'commander']);

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('history.session', null)
            ->where('history.latest_lineup', null)
            ->where('history.last_played', [])
            ->where('history.session_games', [])
            ->where('history.positions_played', [$player->id => ['commander' => 1]])
        );
    }

    public function test_renders_for_a_user_who_has_not_verified_their_email(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertOk();
    }
}
