<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GoogleAuthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
        ]);
    }

    public function test_sends_the_browser_to_google(): void
    {
        Socialite::fake('google');

        $response = $this->get(route('google.redirect'));

        $response->assertRedirect('https://socialite.fake/google/authorize');
    }

    public function test_says_so_when_google_sign_in_is_not_set_up(): void
    {
        config(['services.google.client_id' => null]);

        $response = $this->get(route('google.redirect'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['google' => "Google sign-in isn't set up yet."]);
    }

    public function test_creates_an_account_for_someone_new(): void
    {
        $this->fakeGoogleUser(['id' => 'google-123', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

        $response = $this->get(route('google.callback'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('selector', absolute: false));
        $this->assertSame('google-123', $user->google_id);
        $this->assertSame('Ada Lovelace', $user->name);
        $this->assertSame('ada@example.com', $user->email);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password);
    }

    public function test_signs_in_the_account_linked_to_the_google_account(): void
    {
        $user = User::factory()->create(['google_id' => 'google-123', 'email' => 'old-address@example.com']);
        $this->fakeGoogleUser(['id' => 'google-123', 'email' => 'new-address@example.com']);

        $response = $this->get(route('google.callback'));

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('selector', absolute: false));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_links_a_verified_account_with_the_same_email(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $this->fakeGoogleUser(['id' => 'google-123', 'email' => 'ada@example.com']);

        $this->get(route('google.callback'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-123', $user->refresh()->google_id);
        $this->assertNotNull($user->password);
    }

    public function test_does_not_link_an_account_whose_email_is_unverified(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'ada@example.com']);
        $this->fakeGoogleUser(['id' => 'google-123', 'email' => 'ada@example.com']);

        $response = $this->get(route('google.callback'));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'google' => 'An account with this email is waiting for its email to be verified. Log in with your password and verify it, then Google sign-in will work.',
        ]);
        $this->assertNull($user->refresh()->google_id);
    }

    public function test_does_not_link_an_account_linked_to_another_google_account(): void
    {
        $user = User::factory()->create(['google_id' => 'google-other', 'email' => 'ada@example.com']);
        $this->fakeGoogleUser(['id' => 'google-123', 'email' => 'ada@example.com']);

        $response = $this->get(route('google.callback'));

        $this->assertGuest();
        $response->assertSessionHasErrors([
            'google' => 'This email belongs to an account linked to a different Google account.',
        ]);
        $this->assertSame('google-other', $user->refresh()->google_id);
    }

    public function test_refuses_a_google_account_whose_email_is_unverified(): void
    {
        $this->fakeGoogleUser(['id' => 'google-123', 'email' => 'ada@example.com', 'email_verified' => false]);

        $response = $this->get(route('google.callback'));

        $this->assertGuest();
        $response->assertSessionHasErrors(['google' => 'Your Google account needs a verified email address.']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_asks_for_the_two_factor_code_when_the_account_uses_it(): void
    {
        $user = User::factory()->withTwoFactor()->create(['google_id' => 'google-123']);
        $this->fakeGoogleUser(['id' => 'google-123', 'email' => $user->email]);

        $response = $this->get(route('google.callback'));

        $this->assertGuest();
        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
    }

    public function test_returns_to_the_login_page_when_the_person_cancels_at_google(): void
    {
        $response = $this->get(route('google.callback', ['error' => 'access_denied']));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['google' => 'Google sign-in was cancelled.']);
    }

    public function test_returns_to_the_login_page_when_the_sign_in_attempt_is_not_this_browsers(): void
    {
        $response = $this->get(route('google.callback', ['state' => 'someone-elses-state', 'code' => 'a-code']));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['google' => "Google sign-in didn't finish. Please try again."]);
    }

    public function test_connects_google_to_the_signed_in_account(): void
    {
        $user = User::factory()->create();
        $this->fakeGoogleUser(['id' => 'google-123', 'email' => 'a-different-address@example.com']);
        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('google.connect'))
            ->assertRedirect('https://socialite.fake/google/authorize');

        $response = $this->get(route('google.callback'));

        $response->assertRedirect(route('security.edit'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-123', $user->refresh()->google_id);
    }

    public function test_connecting_google_needs_a_recent_confirmation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('google.connect'));

        $response->assertRedirect(route('password.confirm'));
    }

    public function test_does_not_connect_a_google_account_connected_to_another_account(): void
    {
        User::factory()->create(['google_id' => 'google-123']);
        $user = User::factory()->create();
        $this->fakeGoogleUser(['id' => 'google-123', 'email' => $user->email]);
        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('google.connect'));

        $response = $this->get(route('google.callback'));

        $response->assertRedirect(route('security.edit'));
        $response->assertSessionHasErrors([
            'google' => 'That Google account is already connected to another account here.',
        ]);
        $this->assertNull($user->refresh()->google_id);
    }

    public function test_confirming_with_the_connected_google_account_opens_the_account_page(): void
    {
        $user = User::factory()->create(['password' => null, 'google_id' => 'google-123']);
        $this->fakeGoogleUser(['id' => 'google-123', 'email' => $user->email]);
        $this->actingAs($user)->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->get(route('google.confirm'));

        $response = $this->get(route('google.callback'));

        $response->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertOk();
    }

    public function test_does_not_confirm_with_a_different_google_account(): void
    {
        $user = User::factory()->create(['password' => null, 'google_id' => 'google-123']);
        $this->fakeGoogleUser(['id' => 'google-other', 'email' => $user->email]);
        $this->actingAs($user)->get(route('google.confirm'));

        $response = $this->get(route('google.callback'));

        $response->assertRedirect(route('password.confirm'));
        $response->assertSessionHasErrors([
            'google' => "That isn't the Google account connected to this account.",
        ]);
        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
    }

    public function test_cancelling_a_confirmation_returns_to_the_confirm_page(): void
    {
        $user = User::factory()->create(['password' => null, 'google_id' => 'google-123']);
        $this->actingAs($user)->get(route('google.confirm'));

        $response = $this->get(route('google.callback', ['error' => 'access_denied']));

        $response->assertRedirect(route('password.confirm'));
        $response->assertSessionHasErrors(['google' => 'Google sign-in was cancelled.']);
    }

    public function test_cancelling_a_connection_returns_to_the_account_page(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('google.connect'));

        $response = $this->get(route('google.callback', ['error' => 'access_denied']));

        $response->assertRedirect(route('security.edit'));
        $response->assertSessionHasErrors(['google' => 'Google sign-in was cancelled.']);
    }

    public function test_a_signed_in_user_with_no_google_trip_pending_goes_to_the_selector(): void
    {
        $user = User::factory()->create(['google_id' => 'google-123']);

        $response = $this->actingAs($user)->get(route('google.callback'));

        $response->assertRedirect(route('selector', absolute: false));
    }

    /**
     * Make Google's callback return this account, with a verified email unless told otherwise.
     *
     * @param  array{id: string, email: string, name?: string, email_verified?: bool}  $attributes
     */
    private function fakeGoogleUser(array $attributes): void
    {
        Socialite::fake('google', GoogleUser::fake([
            'email_verified' => true,
            ...$attributes,
        ]));
    }
}
