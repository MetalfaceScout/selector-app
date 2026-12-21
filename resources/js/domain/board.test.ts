import { describe, expect, it } from 'vite-plus/test';
import {
    movePlayer,
    restorePlayer,
    returnAllToPool,
    toBoardPayload,
    toLineupPayload,
} from './board';

describe('movePlayer', () => {
    it('places a pool player in an empty team slot', () => {
        const players = [{ id: 1, zone: 'player-pool', slot: null }];

        const moved = movePlayer(players, 1, { zone: 'red', slot: 0 });

        expect(moved).toEqual([{ id: 1, zone: 'red', slot: 0 }]);
    });

    it('swaps two team players when one is dropped on the other', () => {
        const players = [
            { id: 1, zone: 'red', slot: 0 },
            { id: 2, zone: 'blue', slot: 3 },
        ];

        const moved = movePlayer(players, 1, { zone: 'blue', slot: 3 });

        expect(moved).toEqual([
            { id: 1, zone: 'blue', slot: 3 },
            { id: 2, zone: 'red', slot: 0 },
        ]);
    });

    it('sends the occupant to the pool when a pool player takes their slot', () => {
        const players = [
            { id: 1, zone: 'player-pool', slot: null },
            { id: 2, zone: 'red', slot: 1 },
        ];

        const moved = movePlayer(players, 1, { zone: 'red', slot: 1 });

        expect(moved).toEqual([
            { id: 1, zone: 'red', slot: 1 },
            { id: 2, zone: 'player-pool', slot: null },
        ]);
    });

    it('clears the slot when a team player is dropped on the bench', () => {
        const players = [{ id: 1, zone: 'blue', slot: 5 }];

        const moved = movePlayer(players, 1, { zone: 'bench', slot: null });

        expect(moved).toEqual([{ id: 1, zone: 'bench', slot: null }]);
    });
});

describe('returnAllToPool', () => {
    it('empties both teams and leaves the bench alone', () => {
        const players = [
            { id: 1, zone: 'red', slot: 0 },
            { id: 2, zone: 'blue', slot: 2 },
            { id: 3, zone: 'bench', slot: null },
            { id: 4, zone: 'player-pool', slot: null },
        ];

        const returned = returnAllToPool(players);

        expect(returned).toEqual([
            { id: 1, zone: 'player-pool', slot: null },
            { id: 2, zone: 'player-pool', slot: null },
            { id: 3, zone: 'bench', slot: null },
            { id: 4, zone: 'player-pool', slot: null },
        ]);
    });
});

describe('toBoardPayload', () => {
    it('leaves out players whose add has not been saved yet', () => {
        const board = {
            gametype: 'sm5-6v6',
            players: [
                { id: 4, zone: 'red', slot: 0 },
                { id: -1, zone: 'player-pool', slot: null },
            ],
        };

        const payload = toBoardPayload(board);

        expect(payload.players).toEqual([{ id: 4, zone: 'red', slot: 0 }]);
    });
});

describe('restorePlayer', () => {
    it('returns a player to their old slot when it is still free', () => {
        const board = { gametype: 'sm5-6v6', players: [] };

        const restored = restorePlayer(board, { id: 1, zone: 'blue', slot: 5 });

        expect(restored.players).toEqual([{ id: 1, zone: 'blue', slot: 5 }]);
    });

    it('sends a player to the pool when their slot was taken', () => {
        const board = {
            gametype: 'sm5-6v6',
            players: [{ id: 2, zone: 'red', slot: 0 }],
        };

        const restored = restorePlayer(board, { id: 1, zone: 'red', slot: 0 });

        expect(restored.players).toEqual([
            { id: 2, zone: 'red', slot: 0 },
            { id: 1, zone: 'player-pool', slot: null },
        ]);
    });

    it('sends a player to the pool when their slot no longer exists in 5v5', () => {
        const board = { gametype: 'sm5-5v5', players: [] };

        const restored = restorePlayer(board, { id: 1, zone: 'red', slot: 5 });

        expect(restored.players).toEqual([
            { id: 1, zone: 'player-pool', slot: null },
        ]);
    });
});

describe('toLineupPayload', () => {
    const fullLineup = Array.from({ length: 10 }, (_, index) => ({
        id: index + 1,
        zone: index < 5 ? 'red' : 'blue',
        slot: index % 5,
    }));

    it('lists who sits in every team slot', () => {
        const board = {
            gametype: 'sm5-5v5',
            players: [...fullLineup, { id: 11, zone: 'bench', slot: null }],
        };

        const payload = toLineupPayload(board);

        expect(payload).toEqual({
            gametype: 'sm5-5v5',
            players: fullLineup.map(({ id, zone, slot }) => ({
                id,
                team: zone,
                slot,
            })),
        });
    });

    it('is null while a slot is empty', () => {
        const board = { gametype: 'sm5-5v5', players: fullLineup.slice(1) };

        const payload = toLineupPayload(board);

        expect(payload).toBeNull();
    });

    it('is null while a seated player has not been saved yet', () => {
        const board = {
            gametype: 'sm5-5v5',
            players: [{ id: -1, zone: 'red', slot: 0 }, ...fullLineup.slice(1)],
        };

        const payload = toLineupPayload(board);

        expect(payload).toBeNull();
    });
});
