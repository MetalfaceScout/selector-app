<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Lineup;
use App\Models\Player;
use App\Models\PlaySession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlaySessionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_requests_return_401(): void
    {
        $playSession = PlaySession::factory()->create();

        $this->postJson(route('play-sessions.store'), ['timezone' => 'UTC'])->assertUnauthorized();
        $this->postJson(route('play-sessions.end', $playSession))->assertUnauthorized();

        $this->assertDatabaseCount('play_sessions', 1);
        $this->assertTrue($playSession->fresh()->ends_at->isFuture());
    }

    public function test_starting_a_session_ends_the_running_one_so_counts_start_over(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 21:00', 'America/Denver')->utc());
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create();
        $running = PlaySession::factory()->for($user)->create();
        $lineup = Lineup::factory()->for($user)->for($running)->create();
        $lineup->players()->attach($player, ['team' => 'red', 'slot' => 0, 'position' => 'commander']);

        $response = $this->actingAs($user)->postJson(route('play-sessions.store'), ['timezone' => 'America/Denver']);

        $started = PlaySession::query()->latest('id')->firstOrFail();
        $response->assertCreated()
            ->assertJsonPath('session.id', $started->id)
            ->assertJsonPath('session.games', 0)
            ->assertJsonPath('latest_lineup', null)
            ->assertJsonPath('last_played', [])
            ->assertJsonPath('session_games', []);
        $this->assertTrue($running->fresh()->ends_at->equalTo(now()));
        $this->assertTrue($started->ends_at->equalTo(CarbonImmutable::parse('2026-12-17 04:00', 'America/Denver')));
    }

    public function test_starting_a_session_accepts_an_older_time_zone_name_a_browser_may_send(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('play-sessions.store'), ['timezone' => 'Asia/Calcutta']);

        $response->assertCreated();
        $this->assertDatabaseCount('play_sessions', 1);
    }

    public function test_starting_a_session_rejects_an_unknown_time_zone_with_422(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('play-sessions.store'), ['timezone' => 'Mars/Olympus_Mons']);

        $response->assertUnprocessable()->assertJsonValidationErrors(['timezone']);
        $this->assertDatabaseEmpty('play_sessions');
    }

    public function test_ending_a_session_ends_it_now_so_counts_start_over(): void
    {
        $user = User::factory()->create();
        $player = Player::factory()->for($user)->create();
        $playSession = PlaySession::factory()->for($user)->create();
        $lineup = Lineup::factory()->for($user)->for($playSession)->create();
        $lineup->players()->attach($player, ['team' => 'red', 'slot' => 0, 'position' => 'commander']);
        $this->freezeSecond();

        $response = $this->actingAs($user)->postJson(route('play-sessions.end', $playSession));

        $response->assertOk()
            ->assertJsonPath('session', null)
            ->assertJsonPath('latest_lineup', null)
            ->assertJsonPath('last_played', [])
            ->assertJsonPath('session_games', []);
        $this->assertTrue($playSession->fresh()->ends_at->equalTo(now()));
    }

    public function test_ending_a_session_that_is_already_over_keeps_its_end_time(): void
    {
        $user = User::factory()->create();
        $playSession = PlaySession::factory()->for($user)->ended()->create();
        $endedAt = $playSession->ends_at;

        $response = $this->actingAs($user)->postJson(route('play-sessions.end', $playSession));

        $response->assertOk();
        $this->assertTrue($playSession->fresh()->ends_at->equalTo($endedAt));
    }

    public function test_forbids_ending_another_users_session_with_403(): void
    {
        $otherUsersSession = PlaySession::factory()->create();

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('play-sessions.end', $otherUsersSession));

        $response->assertForbidden();
        $this->assertTrue($otherUsersSession->fresh()->ends_at->isFuture());
    }
}
