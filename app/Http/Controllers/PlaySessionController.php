<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartPlaySessionRequest;
use App\Http\Resources\LineupHistoryResource;
use App\Models\PlaySession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlaySessionController extends Controller
{
    /**
     * Start a new session: end the running one, so game counts and sit-outs start
     * over, and return the new history.
     */
    public function store(StartPlaySessionRequest $request): JsonResponse
    {
        $user = $request->user();

        $user->startPlaySession($request->validated('timezone'));

        return (new LineupHistoryResource($user))->response()->setStatusCode(201);
    }

    /**
     * End a session now. The next run starts a new one.
     */
    public function end(Request $request, PlaySession $playSession): LineupHistoryResource
    {
        $playSession->end();

        return new LineupHistoryResource($request->user());
    }
}
