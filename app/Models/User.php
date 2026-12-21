<?php

namespace App\Models;

use App\MatchmakeMode;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $google_id
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string $gametype
 * @property MatchmakeMode $matchmake_mode
 * @property int|null $center_id
 * @property bool $temp
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['google_id', 'password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'temp' => 'boolean',
            'matchmake_mode' => MatchmakeMode::class,
        ];
    }

    /**
     * Whether the user can sign in with a password. Accounts made with Google start without one.
     */
    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /**
     * @return HasMany<Player, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    /**
     * @return HasMany<Lineup, $this>
     */
    public function lineups(): HasMany
    {
        return $this->hasMany(Lineup::class);
    }

    /**
     * @return HasMany<PlaySession, $this>
     */
    public function playSessions(): HasMany
    {
        return $this->hasMany(PlaySession::class);
    }

    /**
     * The session the user's games are going into now, if one is running.
     */
    public function currentPlaySession(): ?PlaySession
    {
        return $this->playSessions()->current()->latest('id')->first();
    }

    /**
     * End the running session, if any, and start a new one that ends at the next
     * 4 a.m. in the operator's time zone.
     */
    public function startPlaySession(string $timezone): PlaySession
    {
        $this->currentPlaySession()?->end();

        return $this->playSessions()->create(['ends_at' => PlaySession::nextDayStart($timezone)]);
    }
}
