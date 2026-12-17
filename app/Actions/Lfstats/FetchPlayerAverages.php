<?php

namespace App\Actions\Lfstats;

use App\Models\Player;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The list of every lfstats player that player search looks through.
 *
 * @phpstan-type DirectoryEntry array{ipl_id: string, codename: string, avg_mvp: float|null, games_played: int}
 */
class FetchPlayerAverages
{
    public const string CACHE_KEY = 'lfstats.player-averages';

    /**
     * Set after a failed download, so searches stop asking lfstats for a while.
     */
    public const string UNAVAILABLE_KEY = 'lfstats.player-averages.unavailable';

    /**
     * lfstats knows about 1,300 players. Far fewer means a broken response.
     */
    private const int MINIMUM_PLAYER_COUNT = 100;

    private const int CACHE_HOURS = 24;

    private const int RETRY_AFTER_MINUTES = 5;

    /**
     * Download the list, keep only what search needs, and cache it for a day.
     *
     * @return list<DirectoryEntry>
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws ValidationException
     */
    public function handle(): array
    {
        $payload = Http::lfstats()->get('/api/players/averages', ['game_type' => 'sm5'])->throw()->json();

        $validated = Validator::make($payload ?? [], [
            'data' => ['required', 'array', 'min:'.self::MINIMUM_PLAYER_COUNT],
            'data.*.player_IPL_ID' => ['required', 'string', 'regex:'.Player::IPL_ID_PATTERN],
            'data.*.player_name' => ['present', 'nullable', 'string'],
            'data.*.avg_avg_mvp' => ['present', 'nullable', 'numeric'],
            'data.*.games_played' => ['required', 'integer', 'min:0'],
        ])->validate();

        $players = [];

        foreach (Arr::array($validated, 'data') as $row) {
            $player = is_array($row) ? $this->toEntry($row) : null;

            if ($player !== null) {
                $players[] = $player;
            }
        }

        Cache::put(self::CACHE_KEY, $players, now()->addHours(self::CACHE_HOURS));
        Cache::forget(self::UNAVAILABLE_KEY);

        return $players;
    }

    /**
     * Keep what search needs from one validated row. A player with a blank
     * callsign cannot be searched for, so they are left out rather than
     * rejecting the whole list.
     *
     * @param  array<mixed>  $row
     * @return DirectoryEntry|null
     */
    private function toEntry(array $row): ?array
    {
        $codename = $row['player_name'];

        if (! is_string($codename) || trim($codename) === '') {
            return null;
        }

        return [
            'ipl_id' => Arr::string($row, 'player_IPL_ID'),
            'codename' => $codename,
            'avg_mvp' => is_numeric($row['avg_avg_mvp']) ? (float) $row['avg_avg_mvp'] : null,
            'games_played' => (int) $row['games_played'],
        ];
    }

    /**
     * The cached list, downloading it if the cache is empty. Returns null when
     * lfstats cannot supply it; after a failure, it waits a few minutes
     * before asking again rather than retrying on every keystroke.
     *
     * @return list<DirectoryEntry>|null
     */
    public function cached(): ?array
    {
        /** @var list<DirectoryEntry>|null $players */
        $players = Cache::get(self::CACHE_KEY);

        if ($players !== null) {
            return $players;
        }

        if (Cache::has(self::UNAVAILABLE_KEY)) {
            return null;
        }

        try {
            return $this->handle();
        } catch (ConnectionException|RequestException|ValidationException $exception) {
            report($exception);
            Cache::put(self::UNAVAILABLE_KEY, true, now()->addMinutes(self::RETRY_AFTER_MINUTES));

            return null;
        }
    }
}
