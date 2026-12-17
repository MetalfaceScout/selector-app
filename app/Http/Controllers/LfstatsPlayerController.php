<?php

namespace App\Http\Controllers;

use App\Actions\Lfstats\FetchPlayerProfile;
use App\Actions\Lfstats\SearchPlayers;
use App\Actions\Lfstats\UpdatePlayerFromLfstats;
use App\Http\Requests\SearchLfstatsPlayersRequest;
use App\Http\Requests\StoreLfstatsPlayerRequest;
use App\Http\Resources\PlayerResource;
use App\Models\Player;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class LfstatsPlayerController extends Controller
{
    private const string UNAVAILABLE = "lfstats can't be reached right now. Add the player by name and type their ratings instead.";

    /**
     * Search the cached lfstats player list by callsign.
     */
    public function index(SearchLfstatsPlayersRequest $request, SearchPlayers $searchPlayers): JsonResponse
    {
        $matches = $searchPlayers->handle($request->string('search')->value());

        abort_if($matches === null, 503, self::UNAVAILABLE);

        return response()->json($matches);
    }

    /**
     * Where an lfstats player plays and when they last played, to tell apart players who share a callsign.
     *
     * The route takes the IPL id without its `#`, which cannot appear in a URL path.
     */
    public function show(string $iplId, FetchPlayerProfile $fetchPlayerProfile): JsonResponse
    {
        $profile = $this->fromLfstats(fn (): ?array => $fetchPlayerProfile->handle('#'.$iplId));

        abort_if($profile === null, 404, 'lfstats has no player with that IPL id.');

        return response()->json(Arr::only($profile, ['ipl_id', 'codename', 'home_center', 'last_played']));
    }

    /**
     * Add an lfstats player to the user's pool, with their current ratings,
     * at the user's main center.
     */
    public function store(StoreLfstatsPlayerRequest $request, UpdatePlayerFromLfstats $updatePlayer): PlayerResource
    {
        $user = $request->user();

        $player = $user->players()->make([
            'ipl_id' => $request->validated('ipl_id'),
            'center_id' => $user->center_id,
        ]);

        $found = $this->fromLfstats(fn (): bool => $updatePlayer->handle($player));

        if (! $found) {
            throw ValidationException::withMessages(['ipl_id' => 'lfstats has no player with that IPL id.']);
        }

        return new PlayerResource($player->load('positions'));
    }

    /**
     * Bring an lfstats player's name and ratings up to date.
     */
    public function refresh(Player $player, UpdatePlayerFromLfstats $updatePlayer): PlayerResource
    {
        abort_if($player->ipl_id === null, 422, 'This player is not from lfstats.');

        $found = $this->fromLfstats(fn (): bool => $updatePlayer->handle($player));

        abort_unless($found, 422, 'lfstats no longer has this player.');

        return new PlayerResource($player->load('positions'));
    }

    /**
     * Run an lfstats call, turning any failure into a 503 the page can explain.
     * The failure is still reported to the log.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $call
     * @return TResult
     */
    private function fromLfstats(Closure $call): mixed
    {
        try {
            return $call();
        } catch (ConnectionException|RequestException|ValidationException $exception) {
            report($exception);

            abort(503, self::UNAVAILABLE);
        }
    }
}
