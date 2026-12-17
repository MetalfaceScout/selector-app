<?php

namespace App\Http\Resources;

use App\Models\PlaySession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlaySession
 */
class PlaySessionResource extends JsonResource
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
            'started_at' => $this->created_at?->toIso8601String(),
            'is_current' => $this->ends_at->isFuture(),
            'games' => LineupResource::collection($this->whenLoaded('lineups')),
        ];
    }
}
