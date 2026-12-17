<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlayerRequest;
use App\Http\Requests\UpdatePlayerRequest;
use App\Http\Resources\PlayerResource;
use App\Models\Player;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class PlayerController extends Controller
{
    /**
     * Add a player to the signed-in user's pool, at the user's main center.
     */
    public function store(StorePlayerRequest $request): PlayerResource
    {
        $user = $request->user();

        $player = $user->players()->create([
            ...$request->validated(),
            'center_id' => $user->center_id,
        ]);

        return new PlayerResource($player->load('positions'));
    }

    /**
     * Change a player's position lock, center or position ratings.
     *
     * A rating sent here is the operator's estimate, so it replaces any lfstats
     * figures for that position: `games` becomes 0 and accuracy is cleared.
     * Sending null for a position removes its rating.
     */
    public function update(UpdatePlayerRequest $request, Player $player): PlayerResource
    {
        /** @var array{modifier?: string|null, vip?: bool, center_id?: int|null, ratings?: array<string, float|int|string|null>} $changes */
        $changes = $request->validated();

        DB::transaction(function () use ($player, $changes): void {
            $player->update(Arr::only($changes, ['modifier', 'vip', 'center_id']));

            foreach ($changes['ratings'] ?? [] as $position => $avgMvp) {
                if ($avgMvp === null) {
                    $player->positions()->where('position', $position)->delete();

                    continue;
                }

                $player->positions()->updateOrCreate(
                    ['position' => $position],
                    ['avg_mvp' => $avgMvp, 'games' => 0, 'avg_accuracy' => null, 'center_id' => null],
                );
            }
        });

        return new PlayerResource($player->load('positions'));
    }

    /**
     * Soft-delete a player, so past lineups can still name them. Their match lock ends,
     * so their partner plays on their own.
     */
    public function destroy(Player $player): Response
    {
        DB::transaction(function () use ($player): void {
            $player->unlockMatch();
            $player->delete();
        });

        return response()->noContent();
    }
}
