<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Lineup;
use App\Models\Player;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HistoryControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('history'));

        $response->assertRedirect(route('login'));
    }

    public function test_lists_sessions_newest_first_with_their_games_in_the_order_played(): void
    {
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create();
        $yesterday = PlaySession::factory()->for($user)->ended()->create();
        $today = PlaySession::factory()->for($user)->create();
        $yesterdaysGame = $this->gameWith($player, $yesterday);
        $firstGame = $this->gameWith($player, $today, ['gametype' => 'sm5-5v5']);
        $secondGame = $this->gameWith($player, $today);

        $response = $this->actingAs($user)->get(route('history'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('history')
            ->has('sessions.data', 2)
            ->where('sessions.data.0.id', $today->id)
            ->where('sessions.data.0.is_current', true)
            ->has('sessions.data.0.games', 2)
            ->where('sessions.data.0.games.0.id', $firstGame->id)
            ->where('sessions.data.0.games.0.gametype', 'sm5-5v5')
            ->where('sessions.data.0.games.1.id', $secondGame->id)
            ->where('sessions.data.1.id', $yesterday->id)
            ->where('sessions.data.1.is_current', false)
            ->where('sessions.data.1.games.0.id', $yesterdaysGame->id)
        );
    }

    public function test_shows_each_seat_and_still_names_a_player_deleted_since(): void
    {
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create(['codename' => 'Wyvern']);
        $game = Lineup::factory()->for($user)->create();
        $game->players()->attach($player, ['team' => 'blue', 'slot' => 2, 'position' => 'scout']);
        $player->delete();

        $response = $this->actingAs($user)->get(route('history'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sessions.data.0.games.0.seats', fn (Collection $seats): bool => $seats->all() === [[
                'player_id' => $player->id,
                'codename' => 'Wyvern',
                'team' => 'blue',
                'slot' => 2,
                'position' => 'scout',
            ]])
        );
    }

    public function test_leaves_out_other_users_sessions_and_sessions_without_games(): void
    {
        $user = User::factory()->create();
        PlaySession::factory()->for($user)->create();
        Lineup::factory()->create();

        $response = $this->actingAs($user)->get(route('history'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page->has('sessions.data', 0));
    }

    public function test_shows_five_sessions_a_page(): void
    {
        $user = User::factory()->create();
        $sessions = PlaySession::factory()->for($user)->ended()->count(6)
            ->has(Lineup::factory()->for($user))
            ->create();

        $firstPage = $this->actingAs($user)->get(route('history'));
        $secondPage = $this->actingAs($user)->get(route('history', ['page' => 2]));

        $firstPage->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('sessions.data', 5)
            ->where('sessions.data.0.id', $sessions[5]->id)
            ->where('sessions.meta.last_page', 2)
        );
        $secondPage->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('sessions.data', 1)
            ->where('sessions.data.0.id', $sessions[0]->id)
        );
    }

    /**
     * Record a game in the session with the player in red's first slot.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function gameWith(Player $player, PlaySession $playSession, array $attributes = []): Lineup
    {
        $game = Lineup::factory()->for($player->user)->for($playSession)->create($attributes);
        $game->players()->attach($player, ['team' => 'red', 'slot' => 0, 'position' => 'commander']);

        return $game;
    }
}
