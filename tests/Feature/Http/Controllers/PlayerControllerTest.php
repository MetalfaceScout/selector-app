<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Center;
use App\Models\Player;
use App\Models\PlayerPosition;
use App\Models\User;
use App\Position;
use App\PositionLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlayerControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->postJson(route('players.store'), ['codename' => 'Ace']);

        $response->assertUnauthorized();
        $this->assertDatabaseEmpty('players');
    }

    public function test_adds_a_player_to_the_users_pool_and_returns_201(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('players.store'), ['codename' => 'Ace']);

        $response->assertCreated()
            ->assertJsonPath('codename', 'Ace')
            ->assertJsonPath('zone', 'player-pool')
            ->assertJsonPath('slot', null)
            ->assertJsonPath('positions', []);
        $this->assertDatabaseHas('players', [
            'id' => $response->json('id'),
            'user_id' => $user->id,
            'codename' => 'Ace',
        ]);
    }

    public function test_a_new_player_gets_the_users_main_center(): void
    {
        $center = Center::factory()->create();
        $user = User::factory()->create(['center_id' => $center->id]);

        $response = $this->actingAs($user)->postJson(route('players.store'), ['codename' => 'Ace']);

        $response->assertCreated()->assertJsonPath('center_id', $center->id);
    }

    public function test_a_new_player_has_no_center_when_the_user_has_no_main_center(): void
    {
        $user = User::factory()->create(['center_id' => null]);

        $response = $this->actingAs($user)->postJson(route('players.store'), ['codename' => 'Ace']);

        $response->assertCreated()->assertJsonPath('center_id', null);
    }

    #[DataProvider('invalidCodenames')]
    public function test_rejects_an_invalid_codename_with_422(string $codename, string $message): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('players.store'), ['codename' => $codename]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['codename' => $message]);
        $this->assertDatabaseEmpty('players');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidCodenames(): array
    {
        return [
            'missing' => ['', 'The codename field is required.'],
            'two characters' => ['Ab', 'The codename field must be at least 3 characters.'],
            'sixteen characters' => ['Abcdefghijklmnop', 'The codename field must not be greater than 15 characters.'],
        ];
    }

    public function test_saves_a_position_lock_and_center(): void
    {
        $player = Player::factory()->create();
        $center = Center::factory()->create();

        $response = $this->actingAs($player->user)->patchJson(route('players.update', $player), [
            'modifier' => '3hit',
            'center_id' => $center->id,
        ]);

        $response->assertOk()->assertJsonPath('modifier', '3hit');
        $this->assertDatabaseHas('players', ['id' => $player->id, 'modifier' => '3hit', 'center_id' => $center->id]);
    }

    public function test_marks_a_player_as_vip_and_back(): void
    {
        $player = Player::factory()->create();

        $this->actingAs($player->user)->patchJson(route('players.update', $player), ['vip' => true])
            ->assertOk()
            ->assertJsonPath('vip', true);
        $this->assertDatabaseHas('players', ['id' => $player->id, 'vip' => true]);

        $this->actingAs($player->user)->patchJson(route('players.update', $player), ['vip' => false])
            ->assertOk()
            ->assertJsonPath('vip', false);
        $this->assertDatabaseHas('players', ['id' => $player->id, 'vip' => false]);
    }

    public function test_null_clears_the_lock_and_center(): void
    {
        $player = Player::factory()
            ->locked(PositionLock::Medic)
            ->for(Center::factory())
            ->create();

        $response = $this->actingAs($player->user)->patchJson(route('players.update', $player), [
            'modifier' => null,
            'center_id' => null,
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('players', ['id' => $player->id, 'modifier' => null, 'center_id' => null]);
    }

    public function test_a_rating_replaces_lfstats_figures_with_a_manual_estimate(): void
    {
        $player = Player::factory()->create();
        PlayerPosition::factory()->for($player)->create([
            'position' => Position::Scout,
            'avg_mvp' => 11.2,
            'avg_accuracy' => 0.31,
            'games' => 40,
            'center_id' => Center::factory()->create()->id,
        ]);

        $response = $this->actingAs($player->user)->patchJson(route('players.update', $player), [
            'ratings' => ['scout' => 15.5, 'heavy' => 9],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('player_positions', [
            'player_id' => $player->id,
            'position' => 'scout',
            'avg_mvp' => 15.5,
            'avg_accuracy' => null,
            'games' => 0,
            'center_id' => null,
        ]);
        $this->assertDatabaseHas('player_positions', [
            'player_id' => $player->id,
            'position' => 'heavy',
            'avg_mvp' => 9,
            'games' => 0,
        ]);
    }

    public function test_a_null_rating_removes_the_row(): void
    {
        $player = Player::factory()->create();
        PlayerPosition::factory()->for($player)->create(['position' => Position::Commander]);

        $response = $this->actingAs($player->user)->patchJson(route('players.update', $player), [
            'ratings' => ['commander' => null],
        ]);

        $response->assertOk()->assertJsonPath('positions', []);
        $this->assertDatabaseEmpty('player_positions');
    }

    public function test_a_zero_rating_is_kept_as_a_real_rating(): void
    {
        $player = Player::factory()->create();

        $response = $this->actingAs($player->user)->patchJson(route('players.update', $player), [
            'ratings' => ['medic' => 0],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('player_positions', ['player_id' => $player->id, 'position' => 'medic', 'avg_mvp' => 0]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('invalidChanges')]
    public function test_rejects_invalid_changes_with_422_and_saves_nothing(array $changes, string $invalidField): void
    {
        $player = Player::factory()->create();

        $response = $this->actingAs($player->user)->patchJson(route('players.update', $player), $changes);

        $response->assertUnprocessable()->assertJsonValidationErrors([$invalidField]);
        $this->assertDatabaseHas('players', ['id' => $player->id, 'modifier' => null, 'vip' => false, 'center_id' => null]);
        $this->assertDatabaseEmpty('player_positions');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidChanges(): array
    {
        return [
            'unknown lock' => [['modifier' => 'sniper'], 'modifier'],
            'unknown center' => [['center_id' => 999], 'center_id'],
            'vip that is not true or false' => [['vip' => 1], 'vip'],
            'vip set to null' => [['vip' => null], 'vip'],
            'unknown position' => [['ratings' => ['pilot' => 10]], 'ratings'],
            'negative rating' => [['ratings' => ['scout' => -1]], 'ratings.scout'],
            'rating above 99' => [['ratings' => ['scout' => 100]], 'ratings.scout'],
            'rating that is not a number' => [['ratings' => ['scout' => 'fast']], 'ratings.scout'],
        ];
    }

    public function test_forbids_updating_another_users_player_with_403(): void
    {
        $user = User::factory()->create();
        $otherUsersPlayer = Player::factory()->create();

        $response = $this->actingAs($user)->patchJson(route('players.update', $otherUsersPlayer), [
            'modifier' => '3hit',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('players', ['id' => $otherUsersPlayer->id, 'modifier' => null]);
    }

    public function test_soft_deletes_the_player(): void
    {
        $player = Player::factory()->create();

        $response = $this->actingAs($player->user)->deleteJson(route('players.destroy', $player));

        $response->assertNoContent();
        $this->assertSoftDeleted($player);
    }

    public function test_deleting_a_player_ends_their_match_lock(): void
    {
        $player = Player::factory()->create();
        $partner = Player::factory()->for($player->user)->create();
        $player->lockMatchWith($partner, PositionLock::Commander);

        $response = $this->actingAs($player->user)->deleteJson(route('players.destroy', $player));

        $response->assertNoContent();
        $this->assertDatabaseHas('players', ['id' => $partner->id, 'match_partner_id' => null, 'match_modifier' => null]);
        $this->assertDatabaseHas('players', ['id' => $player->id, 'match_partner_id' => null]);
    }

    public function test_forbids_deleting_another_users_player_with_403(): void
    {
        $user = User::factory()->create();
        $otherUsersPlayer = Player::factory()->create();

        $response = $this->actingAs($user)->deleteJson(route('players.destroy', $otherUsersPlayer));

        $response->assertForbidden();
        $this->assertNotSoftDeleted($otherUsersPlayer);
    }
}
