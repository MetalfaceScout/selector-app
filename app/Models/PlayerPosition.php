<?php

namespace App\Models;

use App\Position;
use Database\Factories\PlayerPositionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['position', 'avg_mvp', 'avg_accuracy', 'games', 'center_id'])]
class PlayerPosition extends Model
{
    /** @use HasFactory<PlayerPositionFactory> */
    use HasFactory;

    /**
     * A rating with no games must be manual.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'games' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => Position::class,
            'avg_mvp' => 'float',
            'avg_accuracy' => 'float',
            'games' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }
}
