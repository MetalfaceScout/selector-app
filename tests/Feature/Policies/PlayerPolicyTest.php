<?php

namespace Tests\Feature\Policies;

use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlayerPolicyTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('ownerOnlyAbilities')]
    public function test_allows_the_owner(string $ability): void
    {
        $player = Player::factory()->create();

        $isAllowed = $player->user->can($ability, $player);

        $this->assertTrue($isAllowed);
    }

    #[DataProvider('ownerOnlyAbilities')]
    public function test_forbids_another_user(string $ability): void
    {
        $player = Player::factory()->create();
        $otherUser = User::factory()->create();

        $isAllowed = $otherUser->can($ability, $player);

        $this->assertFalse($isAllowed);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function ownerOnlyAbilities(): array
    {
        return [
            'update' => ['update'],
            'delete' => ['delete'],
        ];
    }
}
