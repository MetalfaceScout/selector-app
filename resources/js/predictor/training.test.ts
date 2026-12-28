import { describe, expect, it } from 'vite-plus/test';
import { winProbability } from '@/domain/predictor';
import { positionPriors } from '@/domain/ratings';
import type { Position } from '@/types';
import { buildRows, fitWeights, positions, train } from './training';
import type { Game, TrainingRow } from './training';

function makeTeam(
    result: string,
    prefix: string,
    mvp: number,
): Game['teams'][number] {
    return {
        result,
        players: positions.map((position) => ({
            ipl_id: `#${prefix}${position}`,
            position,
            mvp,
        })),
    };
}

function makeGame(overrides: Partial<Game> = {}): Game {
    return {
        slug: '4-2-1',
        center: '4-2',
        played_at: '2026-01-01T12:00:00.000Z',
        teams: [makeTeam('win', 'a', 20), makeTeam('loss', 'b', 5)],
        ...overrides,
    };
}

/** Rows where only the commander matters, with some upsets. */
function commanderRows(count: number): TrainingRow[] {
    return Array.from({ length: count }, (_, index) => {
        const upset = index % 4 === 0 ? -1 : 1;
        const noise = index % 8 < 4 ? 6 : -6;

        return {
            center: '4-2',
            gaps: {
                commander: 3 * upset,
                heavy: noise,
                scout: 0,
                ammo: 0,
                medic: 0,
            },
        };
    });
}

describe('buildRows', () => {
    it('rates players only from games before the one being predicted', () => {
        const [first, second] = buildRows([makeGame(), makeGame()]);

        expect(Object.values(first.gaps)).toEqual([0, 0, 0, 0, 0]);
        // One game each, mixed with five games' worth of average.
        expect(second.gaps.commander).toBeCloseTo((20 - 5) / 6);
    });

    it('uses games at the center once there are five of them', () => {
        const elsewhere = Array.from({ length: 5 }, () =>
            makeGame({
                center: '1-1',
                teams: [makeTeam('win', 'a', 2), makeTeam('loss', 'b', 2)],
            }),
        );
        const here = Array.from({ length: 5 }, () => makeGame());

        const rows = buildRows([...elsewhere, ...here, makeGame()]);

        expect(rows[9].gaps.commander).toBeCloseTo(((20 - 5) * 4) / 14);
        expect(rows[10].gaps.commander).toBeCloseTo(((20 - 5) * 5) / 10);
    });

    it('treats a guest as average at their position', () => {
        const guests = makeTeam('win', 'a', 20);
        guests.players.forEach((player) => (player.ipl_id = null));
        const game = makeGame({ teams: [guests, makeTeam('loss', 'b', 5)] });

        const [, second] = buildRows([game, game]);

        expect(second.gaps.commander).toBeCloseTo(
            positionPriors.commander - (5 + 5 * positionPriors.commander) / 6,
        );
    });

    it('skips draws and uneven teams, but still learns ratings from them', () => {
        const uneven = makeGame();
        uneven.teams[1].players.pop();
        const draw = makeGame({
            teams: [makeTeam('draw', 'a', 20), makeTeam('draw', 'b', 5)],
        });

        const rows = buildRows([uneven, draw, makeGame()]);

        expect(rows).toHaveLength(1);
        expect(rows[0].gaps.commander).toBeCloseTo(((20 - 5) * 2) / 7);
    });
});

describe('fitWeights', () => {
    it('finds the position that decides games', () => {
        const weights = fitWeights(commanderRows(400), 0);

        // Winning 3 in 4 with a 3 point lead is a log-odds of ln(3).
        expect(weights.commander).toBeCloseTo(Math.log(3) / 3, 2);
        expect(Math.abs(weights.heavy)).toBeLessThan(0.05);
    });
});

describe('train', () => {
    it('passes a model that beats the summed MVP and fails one that cannot', () => {
        const evenGames = commanderRows(400).map((row) => ({
            ...row,
            gaps: { ...row.gaps, commander: 0, heavy: 0 },
        }));

        expect(train(commanderRows(400)).passed).toBe(true);
        expect(train(evenGames).passed).toBe(false);
    });
});

describe('winProbability', () => {
    it('gives mirrored chances when the teams swap', () => {
        const seat = (position: Position, avg_mvp: number) => ({
            player: { avg_mvp, games_played: 50, positions: [] },
            position,
        });
        const strong = positions.map((position) => seat(position, 20));
        const weak = positions.map((position) => seat(position, 8));
        const weights = fitWeights(commanderRows(400), 0);

        const chance = winProbability(strong, weak, weights);

        expect(chance).toBeGreaterThan(0.5);
        expect(winProbability(weak, strong, weights)).toBeCloseTo(1 - chance);
    });
});
