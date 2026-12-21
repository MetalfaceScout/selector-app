import { describe, expect, it } from 'vite-plus/test';
import type { Player } from '@/types';
import { PLAYER_POOL } from './board';
import {
    lockMatch,
    matchLockBadges,
    matchPositions,
    revertMatchLocks,
    unlockMatch,
} from './match-locks';

function makePlayer(id: number, overrides: Partial<Player> = {}): Player {
    return {
        id,
        codename: `Player ${id}`,
        zone: PLAYER_POOL,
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

function locksOf(players: Player[]): Record<number, unknown> {
    return Object.fromEntries(
        players.map((player) => [player.id, player.match_lock]),
    );
}

describe('lockMatch', () => {
    it('names each player as the other’s partner and frees anyone left behind', () => {
        const players = [
            makePlayer(1, { match_lock: { partner_id: 3, modifier: null } }),
            makePlayer(2),
            makePlayer(3, { match_lock: { partner_id: 1, modifier: null } }),
            makePlayer(4),
        ];

        const locked = lockMatch(players, 1, 2, 'commander');

        expect(locksOf(locked)).toEqual({
            1: { partner_id: 2, modifier: 'commander' },
            2: { partner_id: 1, modifier: 'commander' },
            3: null,
            4: null,
        });
    });

    it('changes the position of an existing lock without ending it', () => {
        const players = lockMatch([makePlayer(1), makePlayer(2)], 1, 2, null);

        expect(locksOf(lockMatch(players, 2, 1, 'medic'))).toEqual({
            1: { partner_id: 2, modifier: 'medic' },
            2: { partner_id: 1, modifier: 'medic' },
        });
    });

    it('clears both players’ own position locks and nobody else’s', () => {
        const players = [
            makePlayer(1, { modifier: 'commander' }),
            makePlayer(2, { modifier: 'medic' }),
            makePlayer(3, { modifier: 'scout' }),
        ];

        const locked = lockMatch(players, 1, 2, null);

        expect(locked.map((player) => player.modifier)).toEqual([
            null,
            null,
            'scout',
        ]);
    });
});

describe('unlockMatch', () => {
    it('ends the lock for both players', () => {
        const players = lockMatch(
            [makePlayer(1), makePlayer(2), makePlayer(3)],
            1,
            2,
            'scout',
        );

        expect(locksOf(unlockMatch(players, 2))).toEqual({
            1: null,
            2: null,
            3: null,
        });
    });
});

describe('revertMatchLocks', () => {
    it('restores only the locks a failed change touched, keeping other edits', () => {
        const before = lockMatch(
            [makePlayer(1), makePlayer(2), makePlayer(3)],
            1,
            2,
            null,
        );
        const after = lockMatch(before, 1, 3, null);
        const editedMeanwhile = after.map((player) =>
            player.id === 3 ? { ...player, vip: true } : player,
        );

        const reverted = revertMatchLocks(editedMeanwhile, before, after);

        expect(locksOf(reverted)).toEqual(locksOf(before));
        expect(reverted[2].vip).toBe(true);
    });

    it('puts back the position locks a failed lock cleared, keeping one set meanwhile', () => {
        const before = [
            makePlayer(1, { match_lock: { partner_id: 2, modifier: null } }),
            makePlayer(2, { match_lock: { partner_id: 1, modifier: null } }),
            makePlayer(3, { modifier: 'medic' }),
        ];
        const after = lockMatch(before, 1, 3, null);
        const editedMeanwhile = after.map((player): Player =>
            player.id === 2 ? { ...player, modifier: 'scout' } : player,
        );

        const reverted = revertMatchLocks(editedMeanwhile, before, after);

        expect(locksOf(reverted)).toEqual(locksOf(before));
        expect(reverted.map((player) => player.modifier)).toEqual([
            null,
            'scout',
            'medic',
        ]);
    });

    it('restores a lock a failed delete ended without clearing position locks', () => {
        const before = [
            makePlayer(1, {
                modifier: 'commander',
                match_lock: { partner_id: 2, modifier: null },
            }),
            makePlayer(2, {
                modifier: '3hit',
                match_lock: { partner_id: 1, modifier: null },
            }),
        ];
        const after = unlockMatch(before, 1);

        expect(revertMatchLocks(after, before, after)).toEqual(before);
    });
});

describe('matchPositions', () => {
    it('keeps only positions the match lock and both players’ own locks allow', () => {
        const player = makePlayer(1, {
            modifier: '1hit',
            match_lock: { partner_id: 2, modifier: null },
        });
        const partner = makePlayer(2, { modifier: 'resupply' });

        expect(matchPositions(player, partner)).toEqual(['ammo', 'medic']);
        expect(
            matchPositions(
                {
                    ...player,
                    match_lock: { partner_id: 2, modifier: 'commander' },
                },
                partner,
            ),
        ).toEqual([]);
    });
});

describe('matchLockBadges', () => {
    it('letters each pair in order of their first player, and skips a lock whose partner is not on the board', () => {
        const players = lockMatch(
            lockMatch(
                [
                    makePlayer(5, { codename: 'Hex' }),
                    makePlayer(1, { codename: 'Ricochet' }),
                    makePlayer(2, {
                        codename: 'Pyro',
                        match_lock: { partner_id: 99, modifier: null },
                    }),
                    makePlayer(4, { codename: 'Nova' }),
                    makePlayer(3, { codename: 'Ember' }),
                ],
                3,
                5,
                null,
            ),
            4,
            1,
            null,
        );

        expect(matchLockBadges(players)).toEqual({
            1: { label: 'A', partner: 'Nova' },
            4: { label: 'A', partner: 'Ricochet' },
            3: { label: 'B', partner: 'Hex' },
            5: { label: 'B', partner: 'Ember' },
        });
    });
});
