<?php

namespace App\Http\Resources;

use App\Models\Player;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Player
 */
class PlayerResource extends JsonResource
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
            'codename' => $this->codename,
            'zone' => $this->zone,
            'slot' => $this->slot,
            'modifier' => $this->modifier,
            'vip' => $this->vip,
            'match_lock' => $this->match_partner_id === null ? null : [
                'partner_id' => $this->match_partner_id,
                'modifier' => $this->match_modifier,
            ],
            'avg_mvp' => $this->avg_mvp,
            'games_played' => $this->games_played,
            'ipl_id' => $this->ipl_id,
            'center_id' => $this->center_id,
            'positions' => PlayerPositionResource::collection($this->whenLoaded('positions')),
        ];
    }
}
