<?php

namespace App\Actions\Lfstats;

use App\Models\Player;
use App\Position;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Sleep;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Copies every SM5 game on lfstats to private storage, for training the win predictor.
 *
 * Games are files rather than rows because deploy.sh keeps ten copies of the database.
 * `games.json` lists every game lfstats counts, and `games/{slug}.json` holds each one.
 *
 * @phpstan-type ListedGame array{slug: string, center: string, played_at: string}
 */
class DownloadGames
{
    public const string INDEX_PATH = 'lfstats/games.json';

    public const string GAMES_DIRECTORY = 'lfstats/games';

    /**
     * lfstats has thousands of games. Far fewer means a broken response.
     */
    private const int MINIMUM_GAME_COUNT = 100;

    private const int SECONDS_BETWEEN_GAMES = 1;

    /**
     * This many failures in a row means lfstats is down, not that a game is odd.
     */
    private const int MAX_FAILURES_IN_A_ROW = 5;

    /**
     * Download the games we don't have yet, oldest first, one a second. Stopping part-way
     * is safe: the next run carries on from there. A game that cannot be read is skipped
     * and tried again next time.
     *
     * @param  int|null  $limit  Download at most this many games.
     * @param  Closure(int, int): void|null  $onProgress  Called after each game with how many are done, and out of how many.
     * @return array{listed: int, saved: int, failed: list<string>}
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws ValidationException
     */
    public function handle(?int $limit = null, ?Closure $onProgress = null): array
    {
        $games = $this->listGames();
        $this->put(self::INDEX_PATH, $games);

        $saved = array_flip(Storage::disk('local')->files(self::GAMES_DIRECTORY));
        $missing = array_values(array_filter(
            $games,
            fn (array $game): bool => ! isset($saved[$this->gamePath($game['slug'])]),
        ));
        $missing = array_slice($missing, 0, $limit);

        $failed = [];
        $failuresInARow = 0;

        foreach ($missing as $index => $game) {
            Sleep::for(self::SECONDS_BETWEEN_GAMES)->seconds();

            try {
                $this->put($this->gamePath($game['slug']), $this->fetchGame($game['slug']));
                $failuresInARow = 0;
            } catch (ConnectionException|RequestException|ValidationException $exception) {
                $failed[] = $game['slug'];
                $failuresInARow++;

                if ($failuresInARow >= self::MAX_FAILURES_IN_A_ROW) {
                    throw $exception;
                }
            }

            if ($onProgress !== null) {
                $onProgress($index + 1, count($missing));
            }
        }

        return [
            'listed' => count($games),
            'saved' => count($missing) - count($failed),
            'failed' => $failed,
        ];
    }

    /**
     * Every SM5 game lfstats counts, oldest first. Games it excludes are never listed.
     *
     * The end date is tomorrow because lfstats uses each center's local date, and Brisbane
     * is ahead of UTC.
     *
     * @return list<ListedGame>
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws ValidationException
     */
    private function listGames(): array
    {
        $payload = Http::lfstats()->timeout(60)->retry(3, 5000)->get('/api/games', [
            'game_type' => 'sm5',
            'start_date' => '2000-01-01',
            'end_date' => now()->addDay()->toDateString(),
        ])->throw()->json();

        $validated = Validator::make($payload ?? [], [
            'data' => ['required', 'array', 'min:'.self::MINIMUM_GAME_COUNT],
        ])->validate();

        $games = [];

        foreach (Arr::array($validated, 'data') as $row) {
            // Checked by hand: the validator is very slow on wildcards over thousands of rows.
            if (! is_array($row)
                || ! is_string($row['game_slug'] ?? null) || preg_match('/^\d+-\d+-\d+$/', $row['game_slug']) !== 1
                || ! is_string($row['center_slug'] ?? null) || preg_match('/^\d+-\d+$/', $row['center_slug']) !== 1
                || ! is_string($row['timestamp'] ?? null) || preg_match('/^\d{4}-\d\d-\d\dT/', $row['timestamp']) !== 1
            ) {
                throw ValidationException::withMessages(['data' => 'lfstats listed a game in a shape we do not know.']);
            }

            $games[] = [
                'slug' => $row['game_slug'],
                'center' => $row['center_slug'],
                'played_at' => $row['timestamp'],
            ];
        }

        usort($games, fn (array $first, array $second): int => [$first['played_at'], $first['slug']] <=> [$second['played_at'], $second['slug']]);

        return $games;
    }

    /**
     * One game exactly as lfstats sends it, with every optional section: about 30 stats a
     * player, and how their MVP was made up. Training uses only a few
     * of them, but keeping the rest means trying another never needs a new download. Only
     * the parts training relies on are checked.
     *
     * lfstats puts the winner first, so team order must never be used as a clue.
     *
     * @return array<mixed>
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws ValidationException
     */
    private function fetchGame(string $slug): array
    {
        $payload = Http::lfstats()->retry(3, 5000)->get("/api/games/{$slug}/stats", [
            'include_penalties' => 'true',
            'include_mvp_components' => 'true',
            'include_highlights' => 'true',
        ])->throw()->json();

        Validator::make($payload ?? [], [
            'game_slug' => ['required', Rule::in([$slug])],
            'teams' => ['present', 'array'],
            'teams.*.result' => ['present', 'nullable', 'string'],
            'teams.*.players' => ['present', 'array'],
            'teams.*.players.*.ipl_id' => ['present', 'nullable', 'string', 'regex:'.Player::IPL_ID_PATTERN],
            'teams.*.players.*.position' => ['present', 'nullable', Rule::enum(Position::class)],
            'teams.*.players.*.mvp' => ['present', 'nullable', 'numeric'],
        ])->validate();

        return Arr::from($payload);
    }

    private function gamePath(string $slug): string
    {
        return self::GAMES_DIRECTORY."/{$slug}.json";
    }

    /**
     * Write the file whole or not at all, so stopping part-way never leaves half a game.
     *
     * @param  array<mixed>  $contents
     */
    private function put(string $path, array $contents): void
    {
        $disk = Storage::disk('local');
        $temporaryPath = "{$path}.tmp";

        if (! $disk->put($temporaryPath, json_encode($contents, JSON_THROW_ON_ERROR)) || ! $disk->move($temporaryPath, $path)) {
            throw new RuntimeException("Could not write {$path}.");
        }
    }
}
