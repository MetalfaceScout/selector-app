<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sidebar_starts_closed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('selector'));

        $response->assertInertia(fn (Assert $page) => $page->where('sidebarOpen', false));
    }

    public function test_the_sidebar_stays_open_once_opened(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withUnencryptedCookie('sidebar_state', 'true')
            ->get(route('selector'));

        $response->assertInertia(fn (Assert $page) => $page->where('sidebarOpen', true));
    }

    public function test_signing_in_forgets_that_the_sidebar_was_open(): void
    {
        $user = User::factory()->create();

        $response = $this->withUnencryptedCookie('sidebar_state', 'true')
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'password',
            ]);

        $this->assertAuthenticatedAs($user);
        $response->assertCookieExpired('sidebar_state');
    }

    public function test_starting_a_guest_session_forgets_that_the_sidebar_was_open(): void
    {
        $response = $this->withUnencryptedCookie('sidebar_state', 'true')
            ->post(route('guest.store'));

        $this->assertAuthenticated();
        $response->assertCookieExpired('sidebar_state');
    }
}
