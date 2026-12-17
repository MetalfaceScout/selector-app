<?php

namespace App\Http\Controllers;

use App\Http\Resources\PlaySessionResource;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HistoryController extends Controller
{
    /**
     * Sessions shown on each page of the history.
     */
    public const int SESSIONS_PER_PAGE = 5;

    /**
     * Show the signed-in user's sessions, newest first, with every game run in each.
     * Sessions without a game are left out.
     */
    public function __invoke(Request $request): Response
    {
        $playSessions = $request->user()->playSessions()
            ->has('lineups')
            ->with(['lineups' => fn (Builder $query) => $query->orderBy('id'), 'lineups.seats.player'])
            ->latest('id')
            ->paginate(self::SESSIONS_PER_PAGE);

        return Inertia::render('history', [
            'sessions' => PlaySessionResource::collection($playSessions),
        ]);
    }
}
