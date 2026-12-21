<?php

namespace App\Actions\Lfstats;

use App\Models\Player;
use App\Position;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type ProfileRating array{position: string, avg_mvp: float, avg_accuracy: float|null, games: int}
 * @phpstan-type Profile array{ipl_id: string, codename: string, home_center: string|null, last_played: string|null, avg_mvp: float|null, games_played: int, positions: list<ProfileRating>}
 */
class FetchPlayerProfile
{
    /**
     * Fetch one player's current lfstats profile by IPL id, from every center or from one.
     *
     * With a center, the MVPs and game counts cover only games played there; a player who
     * never played there comes back with no games and no positions. Positions they have
     * never played are left out of `positions`; a 0 MVP is kept, because it is a real
     * result. Accuracy is already on our 0–1 scale in this response.
     *
     * `games_played` is lfstats' `overall.games`: SM5 games only, at the center when one is
     * given. The top-level `games_played` is not used, because it counts Laserball too and
     * stays career-wide even when a center is given.
     *
     * @param  string|null  $centerSlug  An lfstats center slug such as `4-19`, or null for every center.
     * @return Profile|null Null when lfstats knows no player with this IPL id, or no center with this slug.
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws ValidationException
     */
    public function handle(string $iplId, ?string $centerSlug = null): ?array
    {
        $query = ['game_type' => 'sm5'];

        if ($centerSlug !== null) {
            $query['center'] = $centerSlug;
        }

        $response = Http::lfstats()->get('/api/players/'.rawurlencode(ltrim($iplId, '#')), $query);

        if ($response->notFound()) {
            return null;
        }

        $validated = Validator::make($response->throw()->json() ?? [], [
            'ipl_id' => ['required', 'string', 'regex:'.Player::IPL_ID_PATTERN],
            'callsign' => ['required', 'string'],
            'home_center' => ['present', 'nullable', 'array'],
            'home_center.name' => ['nullable', 'string'],
            'last_played' => ['present', 'nullable', 'date_format:Y-m-d'],
            /*
             * lfstats once ignored `center` without saying so. It now echoes the center back;
             * without that echo, career figures could be stored as if they came from the center.
             */
            'center' => $centerSlug === null ? ['nullable'] : ['required', Rule::in([$centerSlug])],
            'overall' => ['required', 'array'],
            'overall.games' => ['required', 'integer', 'min:0'],
            'overall.avg_mvp' => ['present', 'nullable', 'numeric'],
            'by_position' => ['present', 'array'],
            'by_position.*.position' => ['required', Rule::enum(Position::class)],
            'by_position.*.avg_mvp' => ['present', 'nullable', 'numeric'],
            'by_position.*.avg_accuracy' => ['present', 'nullable', 'numeric', 'between:0,1'],
            'by_position.*.games' => ['required', 'integer', 'min:0'],
        ])->validate();

        $foundIplId = Arr::string($validated, 'ipl_id');

        /*
         * lfstats also resolves member ids and callsigns on this route, so a
         * mistyped id could return somebody else. Only the exact player counts.
         */
        if ($foundIplId !== '#'.ltrim($iplId, '#')) {
            return null;
        }

        $homeCenter = Arr::get($validated, 'home_center.name');
        $lastPlayed = Arr::get($validated, 'last_played');
        $overallMvp = Arr::get($validated, 'overall.avg_mvp');

        return [
            'ipl_id' => $foundIplId,
            'codename' => Arr::string($validated, 'callsign'),
            'home_center' => is_string($homeCenter) ? $homeCenter : null,
            'last_played' => is_string($lastPlayed) ? $lastPlayed : null,
            'avg_mvp' => is_numeric($overallMvp) ? (float) $overallMvp : null,
            'games_played' => (int) Arr::get($validated, 'overall.games'),
            'positions' => $this->ratings(Arr::array($validated, 'by_position')),
        ];
    }

    /**
     * The positions the player has an MVP at. A position lfstats returns
     * with no MVP has never been played, so it is left out.
     *
     * @param  array<mixed>  $byPosition
     * @return list<ProfileRating>
     */
    private function ratings(array $byPosition): array
    {
        $ratings = [];

        foreach ($byPosition as $rating) {
            if (! is_array($rating) || ! is_numeric($rating['avg_mvp'])) {
                continue;
            }

            $ratings[] = [
                'position' => Arr::string($rating, 'position'),
                'avg_mvp' => (float) $rating['avg_mvp'],
                'avg_accuracy' => is_numeric($rating['avg_accuracy']) ? (float) $rating['avg_accuracy'] : null,
                'games' => (int) $rating['games'],
            ];
        }

        return $ratings;
    }
}
