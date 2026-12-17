<?php

namespace App\Actions\Lfstats;

use App\Models\Player;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type Profile from FetchPlayerProfile
 * @phpstan-import-type ProfileRating from FetchPlayerProfile
 */
class UpdatePlayerFromLfstats
{
    /**
     * Games a player needs at their center, at a position, before that center's figures
     * replace their all-centers ones there. MVP depends on the arena, but a handful of games
     * says less about a visitor than their whole record does.
     */
    public const int MIN_CENTER_GAMES = 5;

    public function __construct(private FetchPlayerProfile $fetchPlayerProfile) {}

    /**
     * Copy the player's lfstats profile onto them, looked up by their IPL id.
     * A new, unsaved player is created; an existing one is refreshed.
     *
     * A player with a center is rated from their games there wherever they have
     * MIN_CENTER_GAMES of them, position by position, and from all centers elsewhere;
     * each rating records which. The overall average follows the same rule.
     *
     * Every position lfstats rates replaces ours. A rating typed in for a
     * position lfstats has no games at is kept, because lfstats has nothing
     * better to offer there.
     *
     * @return bool False when lfstats has no player with this IPL id.
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws ValidationException
     */
    public function handle(Player $player): bool
    {
        $iplId = (string) $player->ipl_id;
        $career = $this->fetchPlayerProfile->handle($iplId);

        if ($career === null) {
            return false;
        }

        $center = $player->center;

        /*
         * The player exists (the career profile just came back), so a miss here means lfstats
         * does not know the center. Rate them from all centers rather than refuse them.
         */
        $atCenter = $center === null ? null : $this->fetchPlayerProfile->handle($iplId, $center->lf_center_id);
        $overall = $atCenter !== null && $atCenter['games_played'] >= self::MIN_CENTER_GAMES ? $atCenter : $career;
        $ratings = $this->ratings($career, $atCenter, $center?->id);

        DB::transaction(function () use ($player, $career, $overall, $ratings): void {
            $player->fill([
                'codename' => $career['codename'],
                'avg_mvp' => $overall['avg_mvp'],
                'games_played' => $overall['games_played'],
            ])->save();

            foreach ($ratings as $rating) {
                $player->positions()->updateOrCreate(
                    ['position' => $rating['position']],
                    Arr::except($rating, 'position'),
                );
            }
        });

        return true;
    }

    /**
     * Each position's rating: from the center where the player has enough games there,
     * otherwise from all centers.
     *
     * @param  Profile  $career
     * @param  Profile|null  $atCenter
     * @return list<array{position: string, avg_mvp: float, avg_accuracy: float|null, games: int, center_id: int|null}>
     */
    private function ratings(array $career, ?array $atCenter, ?int $centerId): array
    {
        $ratings = [];

        foreach ($career['positions'] as $rating) {
            $ratings[$rating['position']] = [...$rating, 'center_id' => null];
        }

        foreach ($atCenter['positions'] ?? [] as $rating) {
            if ($rating['games'] >= self::MIN_CENTER_GAMES) {
                $ratings[$rating['position']] = [...$rating, 'center_id' => $centerId];
            }
        }

        return array_values($ratings);
    }
}
