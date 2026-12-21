<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMatchLockRequest;
use App\Models\Player;
use App\PositionLock;
use Illuminate\Http\Response;

class PlayerMatchLockController extends Controller
{
    /**
     * Lock the player and a partner to face each other in every matchmade game, replacing
     * any lock the player had. The modifier keeps the pair at positions it allows.
     */
    public function update(UpdateMatchLockRequest $request, Player $player): Response
    {
        $partner = $request->user()->players()->findOrFail($request->integer('partner_id'));

        $player->lockMatchWith($partner, $request->enum('modifier', PositionLock::class));

        return response()->noContent();
    }

    /**
     * End the player's match lock, for both players in it.
     */
    public function destroy(Player $player): Response
    {
        $player->unlockMatch();

        return response()->noContent();
    }
}
