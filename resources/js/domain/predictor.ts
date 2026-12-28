import type { Position } from '@/types';
import { balanceRating } from './ratings.ts';
import type { RatedPlayer } from './ratings.ts';

/** How much one MVP point of advantage at each position is worth. */
export type PositionWeights = Record<Position, number>;

export type Seat = {
    player: RatedPlayer;
    position: Position;
};

/**
 * How many MVP points better one team is than the other at each position,
 * adding up every player there.
 */
export function positionGaps(team: Seat[], opponents: Seat[]): PositionWeights {
    const gaps: PositionWeights = {
        commander: 0,
        heavy: 0,
        scout: 0,
        ammo: 0,
        medic: 0,
    };

    for (const { player, position } of team) {
        gaps[position] += balanceRating(player, position);
    }

    for (const { player, position } of opponents) {
        gaps[position] -= balanceRating(player, position);
    }

    return gaps;
}

/**
 * The chance, from 0 to 1, that the team ahead by these gaps wins. Swapping
 * the teams gives the opposite chance, because neither side has a head start.
 */
export function chanceFromGaps(
    gaps: PositionWeights,
    weights: PositionWeights,
): number {
    const advantage = (Object.keys(weights) as Position[]).reduce(
        (sum, position) => sum + weights[position] * gaps[position],
        0,
    );

    return 1 / (1 + Math.exp(-advantage));
}

/** The chance, from 0 to 1, that `team` beats `opponents`. */
export function winProbability(
    team: Seat[],
    opponents: Seat[],
    weights: PositionWeights,
): number {
    return chanceFromGaps(positionGaps(team, opponents), weights);
}
