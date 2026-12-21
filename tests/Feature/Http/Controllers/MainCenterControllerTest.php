<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Center;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MainCenterControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $center = Center::factory()->create();

        $response = $this->putJson(route('main-center.update'), ['center_id' => $center->id]);

        $response->assertUnauthorized();
    }

    public function test_saves_the_main_center(): void
    {
        $user = User::factory()->create();
        $center = Center::factory()->create();

        $response = $this->actingAs($user)->putJson(route('main-center.update'), ['center_id' => $center->id]);

        $response->assertNoContent();
        $this->assertSame($center->id, $user->fresh()?->center_id);
    }

    public function test_null_clears_the_main_center(): void
    {
        $user = User::factory()->create(['center_id' => Center::factory()]);

        $response = $this->actingAs($user)->putJson(route('main-center.update'), ['center_id' => null]);

        $response->assertNoContent();
        $this->assertNull($user->fresh()?->center_id);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidBodies')]
    public function test_rejects_an_invalid_center_with_422_and_keeps_the_old_one(array $body): void
    {
        $center = Center::factory()->create();
        $user = User::factory()->create(['center_id' => $center->id]);

        $response = $this->actingAs($user)->putJson(route('main-center.update'), $body);

        $response->assertUnprocessable()->assertJsonValidationErrors(['center_id']);
        $this->assertSame($center->id, $user->fresh()?->center_id);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidBodies(): array
    {
        return [
            'unknown center' => [['center_id' => 999999]],
            'center_id missing' => [[]],
        ];
    }
}
