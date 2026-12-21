<?php

namespace App\Models;

use App\Position;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A player's seat in a lineup: their team, slot and the position that slot plays.
 *
 * @property int $id
 * @property int $lineup_id
 * @property int $player_id
 * @property string $team
 * @property int $slot
 * @property Position $position
 */
class LineupPlayer extends Pivot
{
    /**
     * The pivot table has its own auto-incrementing id.
     *
     * @var bool
     */
    public $incrementing = true;

    /**
     * The pivot table has no timestamps.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slot' => 'integer',
            'position' => Position::class,
        ];
    }

    /**
     * The player in the seat, even if they have been deleted since: they still played.
     *
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class)->withTrashed();
    }
}
