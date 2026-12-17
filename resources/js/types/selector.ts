export type Position = 'commander' | 'heavy' | 'scout' | 'ammo' | 'medic';

/** The values of App\PositionLock. */
export type PositionLock =
    | '3hit'
    | '1hit'
    | 'resupply'
    | 'commander'
    | 'heavy'
    | 'scout'
    | 'ammo'
    | 'medic';

export type PlayerRating = {
    position: Position;
    avg_mvp: number;
    avg_accuracy: number | null;
    games: number;
    /** The center the rating's games were played at; null for all centers or a typed estimate. */
    center_id: number | null;
};

/**
 * Two players who face each other in every matchmade or shuffled game. Both
 * players carry the lock, each naming the other.
 */
export type MatchLock = {
    partner_id: number;
    /** Keeps the pair at positions this lock allows; null for any position. */
    modifier: PositionLock | null;
};

export type Player = {
    id: number;
    codename: string;
    zone: string;
    slot: number | null;
    modifier: PositionLock | null;
    /** Plays every matchmade or shuffled game they are not benched for. */
    vip: boolean;
    match_lock: MatchLock | null;
    avg_mvp: number | null;
    games_played: number;
    ipl_id: string | null;
    center_id: number | null;
    positions: PlayerRating[];
};

export type Center = {
    id: number;
    pretty_name: string;
    short_name: string | null;
};

/**
 * For each player who has played this session, the id of the latest lineup
 * they played in. A lower id means a longer wait; absent means not yet.
 */
export type LastPlayed = Partial<Record<number, number>>;

/** For each player who has played this session, how many games they played. */
export type SessionGames = Partial<Record<number, number>>;

/** How many saved games a player has played at each position; positions never played are absent. */
export type PositionCounts = Partial<Record<Position, number>>;

/** App\Http\Resources\LineupHistoryResource */
export type LineupHistory = {
    /** The running session, or null when the next run starts one. */
    session: { id: number; started_at: string; games: number } | null;
    latest_lineup: { id: number; created_at: string } | null;
    last_played: LastPlayed;
    session_games: SessionGames;
    /** Every session, not just the current one. Players with no saved games are absent. */
    positions_played: Partial<Record<number, PositionCounts>>;
};

/** App\Http\Resources\LineupResource: one game that was run. */
export type HistoryGame = {
    id: number;
    gametype: string;
    played_at: string;
    seats: {
        player_id: number;
        codename: string;
        team: string;
        slot: number;
        position: Position;
    }[];
};

/** App\Http\Resources\PlaySessionResource */
export type HistorySession = {
    id: number;
    started_at: string;
    is_current: boolean;
    games: HistoryGame[];
};

/** One page of a paginated API resource collection. */
export type Paginated<T> = {
    data: T[];
    links: { prev: string | null; next: string | null };
    meta: { current_page: number; last_page: number; total: number };
};

/** A player found in the cached lfstats list (App\Actions\Lfstats\SearchPlayers). */
export type LfstatsMatch = {
    ipl_id: string;
    codename: string;
    avg_mvp: number | null;
    games_played: number;
    /** How many lfstats players have exactly this callsign. */
    same_name_count: number;
};

/** What tells apart lfstats players who share a callsign. */
export type LfstatsPlayerDetails = {
    ipl_id: string;
    codename: string;
    home_center: string | null;
    last_played: string | null;
};
