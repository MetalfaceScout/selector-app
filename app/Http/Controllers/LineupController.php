<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLineupRequest;
use App\Http\Resources\LineupHistoryResource;
use App\Models\Lineup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LineupController extends Controller
{
    /**
     * Run this team: record the lineup in the current session, starting one if
     * none is running, and return the updated history.
     */
    public function store(StoreLineupRequest $request): JsonResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $user): void {
            $playSession = $user->currentPlaySession() ?? $user->startPlaySession($request->validated('timezone'));

            $lineup = $user->lineups()->make(['gametype' => $request->validated('gametype')]);
            $lineup->playSession()->associate($playSession);
            $lineup->save();

            $lineup->players()->attach($request->seats());
        });

        return (new LineupHistoryResource($user))->response()->setStatusCode(201);
    }

    /**
     * Undo a run: forget the lineup, so the sit-out order is what it was before.
     */
    public function destroy(Request $request, Lineup $lineup): LineupHistoryResource
    {
        $lineup->delete();

        return new LineupHistoryResource($request->user());
    }
}
