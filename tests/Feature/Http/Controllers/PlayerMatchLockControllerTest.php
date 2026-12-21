<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Player;
use App\Models\User;
use App\PositionLock;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlayerMatchLockControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $player = Player::factory()->create();
        $partner = Player::factory()->for($player->user)->create();

        $response = $this->putJson(route('players.match-lock.update', $player), [
            'partner_id' => $partner->id,
            'modifier' => null,
        ]);

        $response->assertUnauthorized();
        $this->assertDatabaseHas('players', ['id' => $player->id, 'match_partner_id' => null]);
    }

    public function test_locks_two_players_to_face_each_other_at_a_position(): void
    {
        $player = Player::factory()->create();
        $partner = Player::factory()->for($player->user)->create();

        $response = $this->actingAs($player->user)->putJson(route('players.match-lock.update', $player), [
            'partner_id' => $partner->id,
            'modifier' => 'commander',
        ]);

        $response->assertNoContent();
        $this->assertDatabaseHas('players', ['id' => $player->id, 'match_partner_id' => $partner->id, 'match_modifier' => 'commander']);
        $this->assertDatabaseHas('players', ['id' => $partner->id, 'match_partner_id' => $player->id, 'match_modifier' => 'commander']);
    }

    public function test_changes_the_position_of_a_lock_without_ending_it(): void
    {
        $player = Player::factory()->create();
        $partner = Player::factory()->for($player->user)->create();
        $player->lockMatchWith($partner, PositionLock::Commander);

        $response = $this->actingAs($player->user)->putJson(route('players.match-lock.update', $partner), [
            'partner_id' => $player->id,
            'modifier' => null,
        ]);

        $response->assertNoContent();
        $this->assertDatabaseHas('players', ['id' => $player->id, 'match_partner_id' => $partner->id, 'match_modifier' => null]);
        $this->assertDatabaseHas('players', ['id' => $partner->id, 'match_partner_id' => $player->id, 'match_modifier' => null]);
    }

    public function test_a_match_lock_clears_both_players_own_position_locks(): void
    {
        $player = Player::factory()->locked(PositionLock::Commander)->create();
        $partner = Player::factory()->for($player->user)->locked(PositionLock::Medic)->create();

        $response = $this->actingAs($player->user)->putJson(route('players.match-lock.update', $player), [
            'partner_id' => $partner->id,
            'modifier' => null,
        ]);

        $response->assertNoContent();
        $this->assertDatabaseHas('players', ['id' => $player->id, 'match_partner_id' => $partner->id, 'modifier' => null]);
        $this->assertDatabaseHas('players', ['id' => $partner->id, 'match_partner_id' => $player->id, 'modifier' => null]);
    }

    public function test_a_new_partner_frees_the_old_one(): void
    {
        $player = Player::factory()->create();
        $oldPartner = Player::factory()->for($player->user)->create();
        $newPartner = Player::factory()->for($player->user)->create();
        $player->lockMatchWith($oldPartner, PositionLock::Medic);

        $response = $this->actingAs($player->user)->putJson(route('players.match-lock.update', $player), [
            'partner_id' => $newPartner->id,
            'modifier' => null,
        ]);

        $response->assertNoContent();
        $this->assertDatabaseHas('players', ['id' => $player->id, 'match_partner_id' => $newPartner->id]);
        $this->assertDatabaseHas('players', ['id' => $newPartner->id, 'match_partner_id' => $player->id]);
        $this->assertDatabaseHas('players', ['id' => $oldPartner->id, 'match_partner_id' => null, 'match_modifier' => null]);
    }

    public function test_rejects_a_partner_already_matched_with_someone_else(): void
    {
        $player = Player::factory()->create(['codename' => 'Ricochet']);
        $partner = Player::factory()->for($player->user)->create(['codename' => 'Nova']);
        $partnersPartner = Player::factory()->for($player->user)->create(['codename' => 'Hex']);
        $partner->lockMatchWith($partnersPartner, null);

        $response = $this->actingAs($player->user)->putJson(route('players.match-lock.update', $player), [
            'partner_id' => $partner->id,
            'modifier' => null,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors([
            'partner_id' => 'Nova is already matched with Hex. Unlock them first.',
        ]);
        $this->assertDatabaseHas('players', ['id' => $player->id, 'match_partner_id' => null]);
        $this->assertDatabaseHas('players', ['id' => $partner->id, 'match_partner_id' => $partnersPartner->id]);
    }

    /**
     * @param  Closure(Player, Player): array<string, mixed>  $body
     */
    #[DataProvider('invalidLocks')]
    public function test_rejects_an_invalid_lock_with_422_and_saves_nothing(Closure $body, string $invalidField): void
    {
        $player = Player::factory()->create();
        $partner = Player::factory()->for($player->user)->create();

        $response = $this->actingAs($player->user)->putJson(
            route('players.match-lock.update', $player),
            $body($player, $partner),
        );

        $response->assertUnprocessable()->assertJsonValidationErrors([$invalidField]);
        $this->assertDatabaseMissing('players', ['match_partner_id' => $player->id]);
        $this->assertDatabaseHas('players', ['id' => $player->id, 'match_partner_id' => null]);
    }

    /**
     * @return array<string, array{Closure(Player, Player): array<string, mixed>, string}>
     */
    public static function invalidLocks(): array
    {
        return [
            'no partner' => [fn (Player $player, Player $partner): array => ['modifier' => null], 'partner_id'],
            'the player themselves' => [fn (Player $player, Player $partner): array => ['partner_id' => $player->id, 'modifier' => null], 'partner_id'],
            'another users player' => [fn (Player $player, Player $partner): array => ['partner_id' => Player::factory()->create()->id, 'modifier' => null], 'partner_id'],
            'a deleted player' => [function (Player $player, Player $partner): array {
                $partner->delete();

                return ['partner_id' => $partner->id, 'modifier' => null];
            }, 'partner_id'],
            'unknown position lock' => [fn (Player $player, Player $partner): array => ['partner_id' => $partner->id, 'modifier' => 'sniper'], 'modifier'],
            'no position lock sent' => [fn (Player $player, Player $partner): array => ['partner_id' => $partner->id], 'modifier'],
        ];
    }

    public function test_unlocks_both_players(): void
    {
        $player = Player::factory()->create();
        $partner = Player::factory()->for($player->user)->create();
        $player->lockMatchWith($partner, PositionLock::Commander);

        $response = $this->actingAs($player->user)->deleteJson(route('players.match-lock.destroy', $partner));

        $response->assertNoContent();
        $this->assertDatabaseHas('players', ['id' => $player->id, 'match_partner_id' => null, 'match_modifier' => null]);
        $this->assertDatabaseHas('players', ['id' => $partner->id, 'match_partner_id' => null, 'match_modifier' => null]);
    }

    public function test_forbids_locking_another_users_player_with_403(): void
    {
        $user = User::factory()->create();
        $otherUsersPlayer = Player::factory()->create();
        $otherUsersPartner = Player::factory()->for($otherUsersPlayer->user)->create();

        $response = $this->actingAs($user)->putJson(route('players.match-lock.update', $otherUsersPlayer), [
            'partner_id' => $otherUsersPartner->id,
            'modifier' => null,
        ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('players', ['id' => $otherUsersPlayer->id, 'match_partner_id' => null]);
    }

    public function test_forbids_unlocking_another_users_player_with_403(): void
    {
        $user = User::factory()->create();
        $otherUsersPlayer = Player::factory()->create();
        $otherUsersPartner = Player::factory()->for($otherUsersPlayer->user)->create();
        $otherUsersPlayer->lockMatchWith($otherUsersPartner, null);

        $response = $this->actingAs($user)->deleteJson(route('players.match-lock.destroy', $otherUsersPlayer));

        $response->assertForbidden();
        $this->assertDatabaseHas('players', ['id' => $otherUsersPlayer->id, 'match_partner_id' => $otherUsersPartner->id]);
    }
}
