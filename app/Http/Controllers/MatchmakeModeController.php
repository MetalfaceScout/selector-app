<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMatchmakeModeRequest;
use App\MatchmakeMode;
use Illuminate\Http\Response;

class MatchmakeModeController extends Controller
{
    /**
     * Save which matchmaker the Matchmake button uses.
     */
    public function update(UpdateMatchmakeModeRequest $request): Response
    {
        $user = $request->user();
        $user->matchmake_mode = $request->enum('matchmake_mode', MatchmakeMode::class);
        $user->save();

        return response()->noContent();
    }
}
