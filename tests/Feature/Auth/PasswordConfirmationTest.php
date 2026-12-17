<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_screen_can_be_rendered()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('password.confirm'));

        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('auth/confirm-password'),
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[TestWith([[], true, false])]
    #[TestWith([['password' => null, 'google_id' => 'google-123'], false, true])]
    public function test_confirm_password_screen_offers_what_the_user_can_confirm_with(array $attributes, bool $hasPassword, bool $googleConnected): void
    {
        $user = User::factory()->create($attributes);

        $response = $this->actingAs($user)->get(route('password.confirm'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('hasPassword', $hasPassword)
            ->where('googleConnected', $googleConnected),
        );
    }

    public function test_password_confirmation_requires_authentication()
    {
        $response = $this->get(route('password.confirm'));

        $response->assertRedirect(route('login'));
    }
}
