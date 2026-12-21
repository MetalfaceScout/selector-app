<?php

namespace App\Http\Resources;

use App\Models\PlayerPosition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlayerPosition
 */
class PlayerPositionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'position' => $this->position,
            'avg_mvp' => $this->avg_mvp,
            'avg_accuracy' => $this->avg_accuracy,
            'games' => $this->games,
            'center_id' => $this->center_id,
        ];
    }
}
