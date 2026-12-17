<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class GuestSessionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_temporary_user_signs_them_in_and_redirects_to_the_selector(): void
    {
        $response = $this->post(route('guest.store'));

        $response->assertRedirectToRoute('selector');
        $guest = User::sole();
        $this->assertTrue($guest->temp);
        $this->assertStringEndsWith('@guest.invalid', $guest->email);
        $this->assertAuthenticatedAs($guest);
    }

    public function test_signed_in_user_is_redirected_to_the_selector_without_creating_a_guest(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('guest.store'));

        $response->assertRedirectToRoute('selector');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_returns_429_after_six_guest_sessions_in_one_minute(): void
    {
        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->post(route('guest.store'));
            Auth::logout();
        }

        $response = $this->post(route('guest.store'));

        $response->assertTooManyRequests();
        $this->assertDatabaseCount('users', 6);
    }
}
