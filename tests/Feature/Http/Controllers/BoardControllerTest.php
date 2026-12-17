<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Player;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BoardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->putJson(route('board.update'), ['gametype' => 'sm5-6v6', 'players' => []]);

        $response->assertUnauthorized();
    }

    public function test_saves_the_gametype_and_every_players_placement(): void
    {
        $user = User::factory()->create();
        $ace = Player::factory()->for($user)->create();
        $bolt = Player::factory()->for($user)->onTeam('red', 0)->create();
        $cy = Player::factory()->for($user)->create();

        $response = $this->actingAs($user)->putJson(route('board.update'), [
            'gametype' => 'sm5-5v5',
            'players' => [
                ['id' => $ace->id, 'zone' => 'blue', 'slot' => 4],
                ['id' => $bolt->id, 'zone' => 'player-pool', 'slot' => null],
                ['id' => $cy->id, 'zone' => 'bench', 'slot' => null],
            ],
        ]);

        $response->assertNoContent();
        $this->assertSame('sm5-5v5', $user->refresh()->gametype);
        $this->assertDatabaseHas('players', ['id' => $ace->id, 'zone' => 'blue', 'slot' => 4]);
        $this->assertDatabaseHas('players', ['id' => $bolt->id, 'zone' => 'player-pool', 'slot' => null]);
        $this->assertDatabaseHas('players', ['id' => $cy->id, 'zone' => 'bench', 'slot' => null]);
    }

    public function test_unverified_user_can_save_their_board(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->putJson(route('board.update'), ['gametype' => 'sm5-6v6', 'players' => []]);

        $response->assertNoContent();
    }

    public function test_rejects_another_users_player_with_422(): void
    {
        $user = User::factory()->create();
        $otherUsersPlayer = Player::factory()->create();

        $response = $this->actingAs($user)->putJson(route('board.update'), [
            'gametype' => 'sm5-6v6',
            'players' => [['id' => $otherUsersPlayer->id, 'zone' => 'red', 'slot' => 0]],
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['players.0.id']);
        $this->assertDatabaseHas('players', ['id' => $otherUsersPlayer->id, 'zone' => 'player-pool', 'slot' => null]);
    }

    /**
     * @param  Closure(int, int): array<string, mixed>  $makeBoard
     */
    #[DataProvider('invalidBoards')]
    public function test_rejects_an_invalid_board_with_422_and_saves_nothing(Closure $makeBoard, string $invalidField): void
    {
        $user = User::factory()->create();
        $ace = Player::factory()->for($user)->create();
        $bolt = Player::factory()->for($user)->create();

        $response = $this->actingAs($user)->putJson(route('board.update'), $makeBoard($ace->id, $bolt->id));

        $response->assertUnprocessable()->assertJsonValidationErrors([$invalidField]);
        $this->assertSame('sm5-6v6', $user->refresh()->gametype);
        $this->assertDatabaseHas('players', ['id' => $ace->id, 'zone' => 'player-pool', 'slot' => null]);
        $this->assertDatabaseHas('players', ['id' => $bolt->id, 'zone' => 'player-pool', 'slot' => null]);
    }

    /**
     * @return array<string, array{Closure(int, int): array<string, mixed>, string}>
     */
    public static function invalidBoards(): array
    {
        return [
            'unknown gametype' => [
                fn (int $ace, int $bolt): array => ['gametype' => 'sm5-9v9', 'players' => []],
                'gametype',
            ],
            'unknown zone' => [
                fn (int $ace, int $bolt): array => ['gametype' => 'sm5-6v6', 'players' => [
                    ['id' => $ace, 'zone' => 'green', 'slot' => 0],
                ]],
                'players.0.zone',
            ],
            'team player without a slot' => [
                fn (int $ace, int $bolt): array => ['gametype' => 'sm5-6v6', 'players' => [
                    ['id' => $ace, 'zone' => 'red', 'slot' => null],
                ]],
                'players.0.slot',
            ],
            'pool player with a slot' => [
                fn (int $ace, int $bolt): array => ['gametype' => 'sm5-6v6', 'players' => [
                    ['id' => $ace, 'zone' => 'player-pool', 'slot' => 0],
                ]],
                'players.0.slot',
            ],
            'slot past the end of the 5v5 lineup' => [
                fn (int $ace, int $bolt): array => ['gametype' => 'sm5-5v5', 'players' => [
                    ['id' => $ace, 'zone' => 'red', 'slot' => 5],
                ]],
                'players.0.slot',
            ],
            'two players in one slot' => [
                fn (int $ace, int $bolt): array => ['gametype' => 'sm5-6v6', 'players' => [
                    ['id' => $ace, 'zone' => 'red', 'slot' => 0],
                    ['id' => $bolt, 'zone' => 'red', 'slot' => 0],
                ]],
                'players.1.slot',
            ],
            'same player twice' => [
                fn (int $ace, int $bolt): array => ['gametype' => 'sm5-6v6', 'players' => [
                    ['id' => $ace, 'zone' => 'red', 'slot' => 0],
                    ['id' => $ace, 'zone' => 'blue', 'slot' => 0],
                ]],
                'players.1.id',
            ],
            'unexpected key' => [
                fn (int $ace, int $bolt): array => ['gametype' => 'sm5-6v6', 'players' => [
                    ['id' => $ace, 'zone' => 'player-pool', 'slot' => null, 'user_id' => 1],
                ]],
                'players.0',
            ],
        ];
    }
}
