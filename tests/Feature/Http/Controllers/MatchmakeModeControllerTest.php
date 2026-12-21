<?php

namespace Tests\Feature\Http\Controllers;

use App\MatchmakeMode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MatchmakeModeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->putJson(route('matchmake-mode.update'), ['matchmake_mode' => 'team-totals']);

        $response->assertUnauthorized();
    }

    public function test_a_new_user_gets_close_matchups(): void
    {
        $user = User::factory()->create();

        $this->assertSame(MatchmakeMode::HeadToHead, $user->refresh()->matchmake_mode);
    }

    public function test_saves_the_matchmaker(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->putJson(route('matchmake-mode.update'), ['matchmake_mode' => 'team-totals']);

        $response->assertNoContent();
        $this->assertSame(MatchmakeMode::TeamTotals, $user->fresh()?->matchmake_mode);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidBodies')]
    public function test_rejects_an_unknown_matchmaker_with_422_and_keeps_the_old_one(array $body): void
    {
        $user = User::factory()->create(['matchmake_mode' => MatchmakeMode::TeamTotals]);

        $response = $this->actingAs($user)->putJson(route('matchmake-mode.update'), $body);

        $response->assertUnprocessable()->assertJsonValidationErrors(['matchmake_mode']);
        $this->assertSame(MatchmakeMode::TeamTotals, $user->fresh()?->matchmake_mode);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidBodies(): array
    {
        return [
            'unknown matchmaker' => [['matchmake_mode' => 'social']],
            'matchmaker missing' => [[]],
        ];
    }
}
