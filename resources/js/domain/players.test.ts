import { describe, expect, it } from 'vite-plus/test';
import type { Player } from '@/types';
import { applyPlayerChanges, revertPlayerChanges } from './players';

function makePlayer(overrides: Partial<Player> = {}): Player {
    return {
        id: 1,
        codename: 'Ace',
        zone: 'player-pool',
        slot: null,
        modifier: null,
        vip: false,
        match_lock: null,
        avg_mvp: null,
        games_played: 0,
        ipl_id: null,
        center_id: null,
        positions: [],
        ...overrides,
    };
}

describe('applyPlayerChanges', () => {
    it('turns an lfstats rating into an estimate with no games or accuracy', () => {
        const player = makePlayer({
            positions: [
                {
                    position: 'scout',
                    avg_mvp: 11.2,
                    avg_accuracy: 0.31,
                    games: 40,
                    center_id: null,
                },
            ],
        });

        const changed = applyPlayerChanges(player, {
            ratings: { scout: 15.5 },
        });

        expect(changed.positions).toEqual([
            {
                position: 'scout',
                avg_mvp: 15.5,
                avg_accuracy: null,
                games: 0,
                center_id: null,
            },
        ]);
    });

    it('keeps 0 as a real rating and drops a position set to null', () => {
        const player = makePlayer({
            positions: [
                {
                    position: 'heavy',
                    avg_mvp: 9,
                    avg_accuracy: null,
                    games: 0,
                    center_id: null,
                },
            ],
        });

        const changed = applyPlayerChanges(player, {
            ratings: { heavy: null, medic: 0 },
        });

        expect(changed.positions).toEqual([
            {
                position: 'medic',
                avg_mvp: 0,
                avg_accuracy: null,
                games: 0,
                center_id: null,
            },
        ]);
    });

    it('clears a lock with null and leaves fields it was not given alone', () => {
        const player = makePlayer({ modifier: '3hit', center_id: 7 });

        const changed = applyPlayerChanges(player, { modifier: null });

        expect(changed.modifier).toBeNull();
        expect(changed.center_id).toBe(7);
    });
});

describe('revertPlayerChanges', () => {
    it('restores only the rating that failed, keeping a later edit', () => {
        const before = makePlayer({
            positions: [
                {
                    position: 'scout',
                    avg_mvp: 11,
                    avg_accuracy: 0.3,
                    games: 40,
                    center_id: null,
                },
            ],
        });
        const failedChange = { ratings: { scout: 20 } };
        const afterBothEdits = applyPlayerChanges(
            applyPlayerChanges(before, failedChange),
            { ratings: { ammo: 14 } },
        );

        const reverted = revertPlayerChanges(
            afterBothEdits,
            before,
            failedChange,
        );

        expect(reverted.positions).toEqual([
            {
                position: 'ammo',
                avg_mvp: 14,
                avg_accuracy: null,
                games: 0,
                center_id: null,
            },
            {
                position: 'scout',
                avg_mvp: 11,
                avg_accuracy: 0.3,
                games: 40,
                center_id: null,
            },
        ]);
    });

    it('puts back the previous center when changing it failed', () => {
        const before = makePlayer({ center_id: 3 });
        const failedChange = { center_id: 9 };

        const reverted = revertPlayerChanges(
            applyPlayerChanges(before, failedChange),
            before,
            failedChange,
        );

        expect(reverted.center_id).toBe(3);
    });

    it('turns VIP back off when saving it failed, keeping a lock set meanwhile', () => {
        const before = makePlayer();
        const failedChange = { vip: true };
        const afterBothEdits = applyPlayerChanges(
            applyPlayerChanges(before, failedChange),
            { modifier: 'medic' },
        );

        const reverted = revertPlayerChanges(
            afterBothEdits,
            before,
            failedChange,
        );

        expect(reverted.vip).toBe(false);
        expect(reverted.modifier).toBe('medic');
    });
});
