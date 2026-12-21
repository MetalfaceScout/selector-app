<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateBoardRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class BoardController extends Controller
{
    /**
     * Save the whole board: the gametype and every player's zone and slot.
     *
     * The client sends the entire board each time, so saving the same board twice changes nothing.
     */
    public function update(UpdateBoardRequest $request): Response
    {
        $user = $request->user();

        /** @var array{gametype: string, players: list<array{id: int, zone: string, slot: int|null}>} $board */
        $board = $request->validated();

        DB::transaction(function () use ($user, $board): void {
            $user->gametype = $board['gametype'];
            $user->save();

            $players = $user->players()
                ->findMany(array_column($board['players'], 'id'))
                ->keyBy('id');

            foreach ($board['players'] as $placement) {
                $players->get($placement['id'])
                    ?->fill(['zone' => $placement['zone'], 'slot' => $placement['slot']])
                    ->save();
            }
        });

        return response()->noContent();
    }
}
