import type { Player, Position } from '@/types';

/** The parts of a player that ratings are worked out from. */
export type RatedPlayer = Pick<
    Player,
    'avg_mvp' | 'games_played' | 'positions'
>;

/**
 * The population mean MVP at each position (see .ai/rules/matchmaking.md).
 */
export const positionPriors: Record<Position, number> = {
    commander: 16.81,
    heavy: 14.86,
    scout: 13.59,
    ammo: 14.51,
    medic: 16.21,
};

/**
 * How many games' worth of "average" is mixed into every lfstats figure.
 */
export const PRIOR_GAMES = 5;

/**
 * An average player's overall MVP: the mean of the position priors.
 */
export const OVERALL_PRIOR =
    Object.values(positionPriors).reduce((sum, prior) => sum + prior, 0) /
    Object.values(positionPriors).length;

/**
 * Pull an average from few games toward the prior; with many games the
 * average barely moves.
 */
function shrink(average: number, games: number, prior: number): number {
    return (games * average + PRIOR_GAMES * prior) / (games + PRIOR_GAMES);
}

/**
 * The MVP we expect from the player at this position, or null when they have
 * no rating there.
 *
 * lfstats ratings are shrunk toward the position's prior by how many games
 * they come from. A rating typed into the editor is saved with 0 games and
 * is taken at face value: the operator's judgement is the whole estimate.
 */
export function positionRating(
    player: RatedPlayer,
    position: Position,
): number | null {
    const rating = player.positions.find(
        (candidate) => candidate.position === position,
    );

    if (rating === undefined) {
        return null;
    }

    if (rating.games === 0) {
        return rating.avg_mvp;
    }

    return shrink(rating.avg_mvp, rating.games, positionPriors[position]);
}

/**
 * How many MVP points better (or worse) than average the player is overall.
 *
 * From the lfstats overall average when there is one, shrunk by games
 * played. Otherwise from how far their position ratings sit from each
 * position's prior. A player with no ratings at all is taken as average.
 */
export function playerForm(player: RatedPlayer): number {
    if (player.avg_mvp !== null) {
        return (
            shrink(player.avg_mvp, player.games_played, OVERALL_PRIOR) -
            OVERALL_PRIOR
        );
    }

    const distances = player.positions.map(
        ({ position }) =>
            (positionRating(player, position) ?? positionPriors[position]) -
            positionPriors[position],
    );

    if (distances.length === 0) {
        return 0;
    }

    return (
        distances.reduce((sum, distance) => sum + distance, 0) /
        distances.length
    );
}

/**
 * The number the matchmaker balances with: the player's rating at the
 * position, or, unrated there, the position's prior moved by their form.
 * A regular who has never commanded still counts as a strong player.
 */
export function balanceRating(player: RatedPlayer, position: Position): number {
    return (
        positionRating(player, position) ??
        positionPriors[position] + playerForm(player)
    );
}

/**
 * Whether we know nothing about the player: no lfstats average and no
 * position ratings, as with a new guest.
 */
export function hasNoRatings(player: Player): boolean {
    return player.avg_mvp === null && player.positions.length === 0;
}
