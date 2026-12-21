<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PlaySessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A day of games: the lineups one user ran from when it started until it ended.
 *
 * A session ends by itself at the next 4 a.m. in the operator's time zone, so a
 * night that runs past midnight stays one session. The operator can also end it
 * early. Game counts and sit-outs only look at the current session.
 *
 * @property int $id
 * @property int $user_id
 * @property Carbon $ends_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['ends_at'])]
class PlaySession extends Model
{
    /** @use HasFactory<PlaySessionFactory> */
    use HasFactory;

    /**
     * The local hour a new day starts at, and with it a new session.
     */
    public const int DAY_STARTS_AT_HOUR = 4;

    /**
     * When a session that starts now ends by itself: the next 4 a.m. in this time zone.
     */
    public static function nextDayStart(string $timezone): CarbonImmutable
    {
        $now = CarbonImmutable::now($timezone);
        $dayStart = $now->setTime(self::DAY_STARTS_AT_HOUR, 0);

        $nextDayStart = $now->lessThan($dayStart) ? $dayStart : $dayStart->addDay();

        return $nextDayStart->setTimezone(config('app.timezone'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ends_at' => 'datetime',
        ];
    }

    /**
     * Only sessions still taking games.
     *
     * @param  Builder<PlaySession>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->where('ends_at', '>', now());
    }

    /**
     * Stop the session taking games. A session that has already ended keeps its end time.
     */
    public function end(): void
    {
        if ($this->ends_at->isFuture()) {
            $this->update(['ends_at' => now()]);
        }
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Lineup, $this>
     */
    public function lineups(): HasMany
    {
        return $this->hasMany(Lineup::class);
    }
}
