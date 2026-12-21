<?php

namespace App\Http\Resources;

use App\Models\LineupPlayer;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use stdClass;

/**
 * What the selector needs to know about the user's runs, mostly in the current session.
 *
 * `session` is the running session, with when it started and how many games it has, or
 * null when none is running: the next run starts one.
 *
 * `last_played` maps each player id to the id of the latest lineup they played in this
 * session. Lineup ids only grow, so a lower id means a longer wait. Players who have not
 * played this session are left out, and go first.
 *
 * `session_games` maps each player id to the number of games they played this session,
 * leaving out players with none.
 *
 * `latest_lineup` is the run that "Undo last run" would remove.
 *
 * `positions_played` maps each player id to how many games they have played at each
 * position, in every session, leaving out players and positions with none.
 *
 * @mixin User
 */
class LineupHistoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $playSession = $this->currentPlaySession();

        $positionsPlayed = (object) $this->positionsPlayed();

        if ($playSession === null) {
            return [
                'session' => null,
                'latest_lineup' => null,
                'last_played' => (object) [],
                'session_games' => (object) [],
                'positions_played' => $positionsPlayed,
            ];
        }

        $inThisSession = fn (Builder $query) => $query->where('lineups.play_session_id', $playSession->id);

        $latestLineup = $playSession->lineups()->latest('id')->first();

        $players = $this->players()
            ->withMax(['lineups as last_lineup_id' => $inThisSession], 'id')
            ->withCount(['lineups as session_games' => $inThisSession])
            ->get();

        return [
            'session' => [
                'id' => $playSession->id,
                'started_at' => $playSession->created_at?->toIso8601String(),
                'games' => $playSession->lineups()->count(),
            ],
            'latest_lineup' => $latestLineup === null ? null : [
                'id' => $latestLineup->id,
                'created_at' => $latestLineup->created_at?->toIso8601String(),
            ],
            'last_played' => (object) $players->pluck('last_lineup_id', 'id')->filter()->all(),
            'session_games' => (object) $players->pluck('session_games', 'id')->filter()->all(),
            'positions_played' => $positionsPlayed,
        ];
    }

    /**
     * How many games each of the user's current players has played at each position.
     *
     * @return array<int, array<string, int>>
     */
    private function positionsPlayed(): array
    {
        return LineupPlayer::query()
            ->whereIn('player_id', $this->players()->select('id'))
            ->toBase()
            ->select('player_id', 'position')
            ->selectRaw('count(*) as games')
            ->groupBy('player_id', 'position')
            ->get()
            ->groupBy('player_id')
            ->map(fn (Collection $seats): array => $seats
                ->mapWithKeys(fn (stdClass $seat): array => [$seat->position => (int) $seat->games])
                ->all())
            ->all();
    }
}
