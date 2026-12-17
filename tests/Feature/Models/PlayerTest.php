<?php

namespace Tests\Feature\Models;

use App\Models\Player;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_player_keeps_their_row(): void
    {
        $player = Player::factory()->create();

        $player->delete();

        $this->assertSoftDeleted($player);
    }

    public function test_deleting_a_user_removes_their_players(): void
    {
        $player = Player::factory()->create();

        $player->user->delete();

        $this->assertModelMissing($player);
    }
}
