<?php

namespace App\Http\Controllers;

use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/**
 * Every trip to Google and back: signing in, connecting Google to a signed-in account, and
 * confirming who you are before a sensitive settings change.
 *
 * Google returns all three to the one callback URL registered with Google, so the trip's
 * purpose is kept in the session (`google.intent`) and read when the person comes back.
 */
class GoogleAuthController extends Controller
{
    /**
     * The page each kind of trip returns to when it fails, keyed by intent.
     */
    private const FAILURE_ROUTES = [
        'sign-in' => 'login',
        'connect' => 'security.edit',
        'confirm' => 'password.confirm',
    ];

    /**
     * Send a signed-out visitor to Google to sign in or create an account.
     */
    public function redirect(Request $request): SymfonyRedirectResponse
    {
        return $this->toGoogle($request, 'sign-in');
    }

    /**
     * Send a signed-in user to Google to connect it to their account.
     */
    public function connect(Request $request): SymfonyRedirectResponse
    {
        return $this->toGoogle($request, 'connect');
    }

    /**
     * Send a signed-in user to Google to confirm who they are, in place of their password.
     */
    public function confirm(Request $request): SymfonyRedirectResponse
    {
        return $this->toGoogle($request, 'confirm');
    }

    /**
     * Finish whichever trip the person is coming back from.
     */
    public function callback(Request $request): RedirectResponse
    {
        $user = $request->user();
        $intent = $request->session()->pull('google.intent');

        if ($user === null) {
            $intent = 'sign-in';
        } elseif ($intent !== 'connect' && $intent !== 'confirm') {
            return redirect()->intended(Fortify::redirects('login'));
        }

        if ($request->filled('error')) {
            return $this->failed($intent, 'Google sign-in was cancelled.');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException|GuzzleException) {
            return $this->failed($intent, "Google sign-in didn't finish. Please try again.");
        }

        if ($user === null) {
            return $this->signIn($request, $googleUser);
        }

        return $intent === 'connect'
            ? $this->connectAccount($user, $googleUser)
            : $this->confirmIdentity($request, $user, $googleUser);
    }

    /**
     * Sign in the account Google vouches for, linking or creating it first.
     */
    private function signIn(Request $request, SocialiteUser $googleUser): RedirectResponse
    {
        $email = $googleUser->getEmail();
        $emailIsVerified = $googleUser instanceof AbstractUser
            && ($googleUser->getRaw()['email_verified'] ?? false) === true;

        if (blank($email) || ! $emailIsVerified) {
            return $this->failed('sign-in', 'Your Google account needs a verified email address.');
        }

        $user = User::firstWhere('google_id', $googleUser->getId());

        if ($user === null) {
            $user = User::firstWhere('email', $email);

            if ($user === null) {
                $user = $this->createUser($googleUser, $email);
            } elseif ($user->google_id !== null) {
                return $this->failed('sign-in', 'This email belongs to an account linked to a different Google account.');
            } elseif (! $user->hasVerifiedEmail()) {
                return $this->failed('sign-in', 'An account with this email is waiting for its email to be verified. Log in with your password and verify it, then Google sign-in will work.');
            } else {
                $user->forceFill(['google_id' => $googleUser->getId()])->save();
            }
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $this->challengeTwoFactor($request, $user);
        }

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->intended(Fortify::redirects('login'));
    }

    /**
     * Let the signed-in user sign in with this Google account from now on.
     */
    private function connectAccount(User $user, SocialiteUser $googleUser): RedirectResponse
    {
        $owner = User::firstWhere('google_id', $googleUser->getId());

        if ($owner !== null && ! $owner->is($user)) {
            return $this->failed('connect', 'That Google account is already connected to another account here.');
        }

        $user->forceFill(['google_id' => $googleUser->getId()])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Google account connected.']);

        return to_route('security.edit');
    }

    /**
     * Count signing in to the connected Google account as confirming the password.
     */
    private function confirmIdentity(Request $request, User $user, SocialiteUser $googleUser): RedirectResponse
    {
        if ($user->google_id !== $googleUser->getId()) {
            return $this->failed('confirm', "That isn't the Google account connected to this account.");
        }

        $request->session()->passwordConfirmed();

        return redirect()->intended(Fortify::redirects('password-confirmation'));
    }

    /**
     * Remember why the person is going to Google, then send them there.
     */
    private function toGoogle(Request $request, string $intent): SymfonyRedirectResponse
    {
        if (blank(config('services.google.client_id'))) {
            return $this->failed($intent, "Google sign-in isn't set up yet.");
        }

        $request->session()->put('google.intent', $intent);

        return Socialite::driver('google')->redirect();
    }

    /**
     * Create an account for someone new, with the email Google has verified and no password.
     */
    private function createUser(SocialiteUser $googleUser, string $email): User
    {
        return User::forceCreate([
            'name' => $googleUser->getName() ?: Str::before($email, '@'),
            'email' => $email,
            'google_id' => $googleUser->getId(),
            'email_verified_at' => now(),
        ]);
    }

    /**
     * Hand over to Fortify's two-factor challenge, as a password login would.
     *
     * Fortify's challenge page signs in whoever `login.id` in the session names, once the
     * code is right, so the account stays protected by the second factor its owner turned on.
     */
    private function challengeTwoFactor(Request $request, User $user): RedirectResponse
    {
        $request->session()->put([
            'login.id' => $user->getKey(),
            'login.remember' => false,
        ]);

        TwoFactorAuthenticationChallenged::dispatch($user);

        return to_route('two-factor.login');
    }

    /**
     * Go back to the page the trip started from, with a message under its Google button.
     */
    private function failed(string $intent, string $message): RedirectResponse
    {
        return to_route(self::FAILURE_ROUTES[$intent])->withErrors(['google' => $message]);
    }
}
