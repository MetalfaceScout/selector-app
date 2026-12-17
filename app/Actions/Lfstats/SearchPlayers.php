<?php

namespace App\Actions\Lfstats;

use Illuminate\Support\Str;

/**
 * @phpstan-import-type DirectoryEntry from FetchPlayerAverages
 *
 * @phpstan-type SearchMatch array{ipl_id: string, codename: string, avg_mvp: float|null, games_played: int, same_name_count: int}
 */
class SearchPlayers
{
    public const int LIMIT = 8;

    public function __construct(private FetchPlayerAverages $fetchPlayerAverages) {}

    /**
     * Find lfstats players by callsign, ignoring case: exact matches first,
     * then names that start with the search, then names that contain it.
     * Within each group, the players with the most games come first.
     *
     * Callsigns are not unique, so every match is listed and `same_name_count`
     * says how many lfstats players share that exact name.
     *
     * @return list<SearchMatch>|null Null when lfstats cannot be reached.
     */
    public function handle(string $search): ?array
    {
        $players = $this->fetchPlayerAverages->cached();

        if ($players === null) {
            return null;
        }

        $needle = $this->normalize($search);
        $nameCounts = [];
        $matches = [];

        foreach ($players as $player) {
            $name = $this->normalize($player['codename']);
            $nameCounts[$name] = ($nameCounts[$name] ?? 0) + 1;
            $rank = $this->matchRank($name, $needle);

            if ($rank !== null) {
                $matches[] = ['rank' => $rank, 'player' => $player];
            }
        }

        usort($matches, fn (array $first, array $second): int => [$first['rank'], $second['player']['games_played']]
            <=> [$second['rank'], $first['player']['games_played']]);

        return array_map(fn (array $match): array => [
            ...$match['player'],
            'same_name_count' => $nameCounts[$this->normalize($match['player']['codename'])],
        ], array_slice($matches, 0, self::LIMIT));
    }

    private function normalize(string $name): string
    {
        return Str::lower(trim($name));
    }

    /**
     * 0 for an exact match, 1 for a prefix, 2 for anywhere in the name, null for no match.
     */
    private function matchRank(string $name, string $needle): ?int
    {
        return match (true) {
            $name === $needle => 0,
            str_starts_with($name, $needle) => 1,
            str_contains($name, $needle) => 2,
            default => null,
        };
    }
}
