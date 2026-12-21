<?php

namespace App\Http\Controllers;

use App\Http\Resources\LineupHistoryResource;
use App\Http\Resources\PlayerResource;
use App\Models\Center;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SelectorController extends Controller
{
    /**
     * Show the team selector with the signed-in user's players and the centers they can pick.
     */
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('selector', [
            'players' => PlayerResource::collection(
                $user->players()->with('positions')->orderBy('id')->get(),
            ),
            'gametype' => $user->gametype,
            'mainCenterId' => $user->center_id,
            'matchmakeMode' => $user->matchmake_mode,
            // Centers are saved in lfstats' busiest-first order, so id order is that order.
            'centers' => Center::query()->orderBy('id')->get(['id', 'pretty_name', 'short_name']),
            'history' => new LineupHistoryResource($user),
        ]);
    }
}
