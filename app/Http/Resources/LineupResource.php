<?php

namespace App\Http\Resources;

use App\Models\Lineup;
use App\Models\LineupPlayer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One game that was run: who played on which team, in which slot and at which position.
 *
 * @mixin Lineup
 */
class LineupResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'gametype' => $this->gametype,
            'played_at' => $this->created_at?->toIso8601String(),
            'seats' => $this->whenLoaded('seats', fn () => $this->seats->map(fn (LineupPlayer $seat): array => [
                'player_id' => $seat->player_id,
                'codename' => $seat->player->codename,
                'team' => $seat->team,
                'slot' => $seat->slot,
                'position' => $seat->position,
            ])),
        ];
    }
}
