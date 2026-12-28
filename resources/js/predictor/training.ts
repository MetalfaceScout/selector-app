import type { Position } from '@/types';
import { chanceFromGaps, positionGaps } from '../domain/predictor.ts';
import type { PositionWeights, Seat } from '../domain/predictor.ts';
import type { RatedPlayer } from '../domain/ratings.ts';

/** A downloaded game (App\Actions\Lfstats\DownloadGames). */
export type Game = {
    slug: string;
    center: string;
    played_at: string;
    teams: {
        result: string | null;
        players: {
            ipl_id: string | null;
            position: Position | null;
            mvp: number | null;
        }[];
    }[];
};

/**
 * One game to learn from. The gaps are the winner's minus the loser's, so a
 * good model gives every row a chance above 50%. lfstats lists the winner
 * first; measuring this way, there is no team order to give the result away.
 */
export type TrainingRow = {
    center: string;
    gaps: PositionWeights;
};

export type Score = {
    games: number;
    /** Average surprise at the results: lower is better, 0.693 is a coin flip. */
    logLoss: number;
    /** How often the favourite won. */
    accuracy: number;
};

/** Matches UpdatePlayerFromLfstats::MIN_CENTER_GAMES. */
const MIN_CENTER_GAMES = 5;
const MIN_TEAM_SIZE = 5;
const MAX_TEAM_SIZE = 7;
const PENALTIES = [0.001, 0.01, 0.1, 1, 10];
const TRAINING_STEPS = 1000;

export const positions: Position[] = [
    'commander',
    'heavy',
    'scout',
    'ammo',
    'medic',
];

type Tally = { games: number; total: number };
type PlayerRecord = { overall: Tally; positions: Map<Position, Tally> };

/** Every player's results so far, at each center and at all of them. */
class PlayerHistory {
    private readonly records = new Map<string, PlayerRecord>();

    add(iplId: string, center: string, position: Position, mvp: number): void {
        for (const key of [iplId, `${iplId}@${center}`]) {
            let record = this.records.get(key);

            if (record === undefined) {
                record = {
                    overall: { games: 0, total: 0 },
                    positions: new Map(),
                };
                this.records.set(key, record);
            }

            const atPosition = record.positions.get(position) ?? {
                games: 0,
                total: 0,
            };
            record.positions.set(position, atPosition);

            for (const tally of [record.overall, atPosition]) {
                tally.games += 1;
                tally.total += mvp;
            }
        }
    }

    /**
     * The player as the app would have rated them that day: from their games
     * at this center where they have enough, otherwise from every center.
     */
    playerAt(iplId: string | null, center: string): RatedPlayer {
        const career = iplId === null ? undefined : this.records.get(iplId);

        if (career === undefined) {
            return { avg_mvp: null, games_played: 0, positions: [] };
        }

        const local = this.records.get(`${iplId}@${center}`);
        const pick = (all: Tally, here: Tally | undefined): Tally =>
            here !== undefined && here.games >= MIN_CENTER_GAMES ? here : all;
        const overall = pick(career.overall, local?.overall);

        return {
            avg_mvp: overall.total / overall.games,
            games_played: overall.games,
            positions: [...career.positions].map(([position, all]) => {
                const tally = pick(all, local?.positions.get(position));

                return {
                    position,
                    avg_mvp: tally.total / tally.games,
                    avg_accuracy: null,
                    games: tally.games,
                    center_id: null,
                };
            }),
        };
    }
}

/**
 * Turn games, oldest first, into rows. Players are rated only from games
 * before each one: a game that counted toward its own ratings would make the
 * model look better than it is. Games that can't be learned from still count
 * toward later ratings, as they do on lfstats.
 */
export function buildRows(games: Game[]): TrainingRow[] {
    const history = new PlayerHistory();
    const rows: TrainingRow[] = [];

    for (const game of games) {
        const row = toRow(game, history);

        if (row !== null) {
            rows.push(row);
        }

        for (const { ipl_id, position, mvp } of game.teams.flatMap(
            (team) => team.players,
        )) {
            if (ipl_id !== null && position !== null && mvp !== null) {
                history.add(ipl_id, game.center, position, mvp);
            }
        }
    }

    return rows;
}

/** Null for a draw, uneven teams, or anything but 5v5 to 7v7. */
function toRow(game: Game, history: PlayerHistory): TrainingRow | null {
    const teams = game.teams.filter((team) => team.players.length > 0);
    const winner = teams.find((team) => team.result === 'win');
    const loser = teams.find((team) => team.result === 'loss');

    if (teams.length !== 2 || winner === undefined || loser === undefined) {
        return null;
    }

    const size = winner.players.length;
    const lineup = (team: Game['teams'][number]): string =>
        team.players
            .map((player) => player.position ?? 'unknown')
            .sort()
            .join();

    if (
        size < MIN_TEAM_SIZE ||
        size > MAX_TEAM_SIZE ||
        lineup(winner) !== lineup(loser) ||
        lineup(winner).includes('unknown')
    ) {
        return null;
    }

    const seats = (team: Game['teams'][number]): Seat[] =>
        team.players.map((player) => ({
            player: history.playerAt(player.ipl_id, game.center),
            position: player.position as Position,
        }));

    return {
        center: game.center,
        gaps: positionGaps(seats(winner), seats(loser)),
    };
}

/**
 * Logistic regression by gradient descent: start from no opinion and nudge
 * the weights, step by step, toward whatever makes the real results less
 * surprising. The penalty holds weights back from chasing luck.
 */
export function fitWeights(
    rows: TrainingRow[],
    penalty: number,
): PositionWeights {
    const weights = sameWeight(0);
    const meanSquare =
        rows.reduce(
            (sum, { gaps }) =>
                sum + positions.reduce((s, p) => s + gaps[p] * gaps[p], 0),
            0,
        ) / rows.length;
    // The largest step that is certain never to overshoot.
    const stepSize = 1 / (meanSquare / 4 + penalty);

    for (let step = 0; step < TRAINING_STEPS; step++) {
        const pull = sameWeight(0);

        for (const { gaps } of rows) {
            const surprise = 1 - chanceFromGaps(gaps, weights);

            for (const position of positions) {
                pull[position] += surprise * gaps[position];
            }
        }

        for (const position of positions) {
            weights[position] +=
                stepSize *
                (pull[position] / rows.length - penalty * weights[position]);
        }
    }

    return weights;
}

/** The simple rival to beat: every position's MVP counts the same. */
export function fitSummedMvp(rows: TrainingRow[]): PositionWeights {
    const summed = rows.map(({ center, gaps }) => ({
        center,
        gaps: {
            ...sameWeight(0),
            commander: positions.reduce((sum, p) => sum + gaps[p], 0),
        },
    }));

    return sameWeight(fitWeights(summed, 0).commander);
}

function sameWeight(weight: number): PositionWeights {
    return {
        commander: weight,
        heavy: weight,
        scout: weight,
        ammo: weight,
        medic: weight,
    };
}

export function score(rows: TrainingRow[], weights: PositionWeights): Score {
    let surprise = 0;
    let correct = 0;

    for (const { gaps } of rows) {
        const chance = chanceFromGaps(gaps, weights);
        surprise -= Math.log(Math.max(chance, 1e-12));
        correct += chance > 0.5 ? 1 : chance === 0.5 ? 0.5 : 0;
    }

    return {
        games: rows.length,
        logLoss: surprise / rows.length,
        accuracy: correct / rows.length,
    };
}

/**
 * Whether predictions mean what they say: of the games where the favourite
 * was given 60–70%, did the favourite win about that often?
 */
export function calibration(
    rows: TrainingRow[],
    weights: PositionWeights,
): { from: number; games: number; predicted: number; won: number }[] {
    return [0.5, 0.6, 0.7, 0.8, 0.9].flatMap((from) => {
        const inBand = rows
            .map(({ gaps }) => chanceFromGaps(gaps, weights))
            .filter((chance) => {
                const favourite = Math.max(chance, 1 - chance);

                return favourite >= from && favourite < from + 0.1;
            });

        return inBand.length === 0
            ? []
            : [
                  {
                      from,
                      games: inBand.length,
                      predicted:
                          inBand.reduce((s, c) => s + Math.max(c, 1 - c), 0) /
                          inBand.length,
                      won:
                          inBand.filter((chance) => chance > 0.5).length /
                          inBand.length,
                  },
              ];
    });
}

/**
 * Learn from the oldest 70%, choose the penalty on the next 15%, and test
 * once on the newest 15%. It passes only by beating the summed MVP and a
 * coin flip there. The weights to use are then learned from every game.
 */
export function train(rows: TrainingRow[]) {
    const tuneFrom = Math.floor(rows.length * 0.7);
    const testFrom = Math.floor(rows.length * 0.85);
    const oldest = rows.slice(0, tuneFrom);
    const tuning = rows.slice(tuneFrom, testFrom);
    const beforeTest = rows.slice(0, testFrom);
    const test = rows.slice(testFrom);

    const penalty = PENALTIES.map((candidate) => ({
        candidate,
        logLoss: score(tuning, fitWeights(oldest, candidate)).logLoss,
    })).reduce((best, next) =>
        next.logLoss < best.logLoss ? next : best,
    ).candidate;

    const tested = fitWeights(beforeTest, penalty);
    const model = score(test, tested);
    const summedMvp = score(test, fitSummedMvp(beforeTest));

    return {
        weights: fitWeights(rows, penalty),
        penalty,
        test,
        tested,
        model,
        summedMvp,
        passed:
            model.logLoss < summedMvp.logLoss && model.logLoss < Math.log(2),
    };
}
