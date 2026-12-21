<?php

namespace App\Models;

use App\PositionLock;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A player in one operator's pool.
 *
 * @property int $id
 * @property int $user_id
 * @property string $codename
 * @property string $zone
 * @property int|null $slot
 * @property PositionLock|null $modifier
 * @property bool $vip
 * @property int|null $match_partner_id
 * @property PositionLock|null $match_modifier
 * @property float|null $avg_mvp
 * @property int $games_played
 * @property string|null $ipl_id
 * @property int|null $center_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['codename', 'zone', 'slot', 'modifier', 'vip', 'match_partner_id', 'match_modifier', 'avg_mvp', 'games_played', 'ipl_id', 'center_id'])]
class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory, SoftDeletes;

    /**
     * An lfstats IPL id as we store it: `#` and then letters and digits, such as `#kzWkJy`.
     */
    public const string IPL_ID_PATTERN = '/^#[A-Za-z0-9]+$/';

    /**
     * Mirror the column defaults so newly created players have them without re-reading its row
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'zone' => 'player-pool',
        'games_played' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slot' => 'integer',
            'modifier' => PositionLock::class,
            'vip' => 'boolean',
            'match_modifier' => PositionLock::class,
            'avg_mvp' => 'float',
            'games_played' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The player this one faces in every matchmade game, when they have a match lock.
     *
     * @return BelongsTo<Player, $this>
     */
    public function matchPartner(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'match_partner_id');
    }

    /**
     * @return BelongsTo<Center, $this>
     */
    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    /**
     * @return HasMany<PlayerPosition, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(PlayerPosition::class);
    }

    /**
     * The lineups this player has played in, with their `team`, `slot` and `position`.
     *
     * @return BelongsToMany<Lineup, $this>
     */
    public function lineups(): BelongsToMany
    {
        return $this->belongsToMany(Lineup::class)->withPivot(['team', 'slot', 'position']);
    }

    /**
     * Lock this player and the partner to face each other in every matchmade game, at
     * positions the modifier allows when one is given. Both rows name each other, their
     * own position locks are cleared, and a lock either of them had with someone else ends.
     */
    public function lockMatchWith(Player $partner, ?PositionLock $modifier): void
    {
        DB::transaction(function () use ($partner, $modifier): void {
            if (! in_array($this->match_partner_id, [null, $partner->id], true)) {
                $this->unlockMatch();
            }

            if (! in_array($partner->match_partner_id, [null, $this->id], true)) {
                $partner->unlockMatch();
            }

            $this->update(['match_partner_id' => $partner->id, 'match_modifier' => $modifier, 'modifier' => null]);
            $partner->update(['match_partner_id' => $this->id, 'match_modifier' => $modifier, 'modifier' => null]);
        });
    }

    /**
     * End this player's match lock, for both players in it.
     */
    public function unlockMatch(): void
    {
        if ($this->match_partner_id === null) {
            return;
        }

        DB::transaction(function (): void {
            Player::withTrashed()
                ->whereKey($this->match_partner_id)
                ->update(['match_partner_id' => null, 'match_modifier' => null]);

            $this->update(['match_partner_id' => null, 'match_modifier' => null]);
        });
    }
}
