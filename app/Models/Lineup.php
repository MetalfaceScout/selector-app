<?php

namespace App\Models;

use Database\Factories\LineupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A lineup the operator ran: who played, on which team and in which slot.
 *
 * The lineups in the user's current session decide who sits out next. Undoing
 * a run deletes the lineup outright, because it records a game that did not happen.
 *
 * @property int $id
 * @property int $user_id
 * @property int $play_session_id
 * @property string $gametype
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['gametype'])]
class Lineup extends Model
{
    /** @use HasFactory<LineupFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<PlaySession, $this>
     */
    public function playSession(): BelongsTo
    {
        return $this->belongsTo(PlaySession::class);
    }

    /**
     * The players who played, with their `team`, `slot` and `position` on the pivot.
     *
     * @return BelongsToMany<Player, $this>
     */
    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class)->withPivot(['team', 'slot', 'position']);
    }

    /**
     * The same pivot rows as models, each with its player, including players deleted since.
     *
     * @return HasMany<LineupPlayer, $this>
     */
    public function seats(): HasMany
    {
        return $this->hasMany(LineupPlayer::class);
    }
}
