import { describe, expect, it } from 'vite-plus/test';
import type { Player } from '@/types';
import {
    OVERALL_PRIOR,
    balanceRating,
    playerForm,
    positionRating,
} from './ratings';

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

describe('positionRating', () => {
    it('pulls an lfstats rating from few games toward the position average', () => {
        const player = makePlayer({
            positions: [
                {
                    position: 'scout',
                    avg_mvp: 20,
                    avg_accuracy: 0.3,
                    games: 5,
                    center_id: null,
                },
            ],
        });

        const rating = positionRating(player, 'scout');

        expect(rating).toBeCloseTo((5 * 20 + 5 * 13.59) / 10);
    });

    it('takes a typed rating at face value', () => {
        const player = makePlayer({
            positions: [
                {
                    position: 'commander',
                    avg_mvp: 25,
                    avg_accuracy: null,
                    games: 0,
                    center_id: null,
                },
            ],
        });

        const rating = positionRating(player, 'commander');

        expect(rating).toBe(25);
    });

    it('is null for a position the player has no rating at', () => {
        const player = makePlayer();

        const rating = positionRating(player, 'medic');

        expect(rating).toBeNull();
    });
});

describe('playerForm', () => {
    it('comes from the lfstats overall average, shrunk by games played', () => {
        const player = makePlayer({ avg_mvp: 20, games_played: 15 });

        const form = playerForm(player);

        expect(form).toBeCloseTo((15 / 20) * (20 - OVERALL_PRIOR));
    });

    it('comes from typed ratings when there is no overall average', () => {
        const player = makePlayer({
            positions: [
                {
                    position: 'commander',
                    avg_mvp: 16.81 + 4,
                    avg_accuracy: null,
                    games: 0,
                    center_id: null,
                },
                {
                    position: 'medic',
                    avg_mvp: 16.21 - 2,
                    avg_accuracy: null,
                    games: 0,
                    center_id: null,
                },
            ],
        });

        const form = playerForm(player);

        expect(form).toBeCloseTo(1);
    });
});

describe('balanceRating', () => {
    it('moves the position average by the player’s form where they are unrated', () => {
        const player = makePlayer({
            positions: [
                {
                    position: 'commander',
                    avg_mvp: 16.81 + 3,
                    avg_accuracy: null,
                    games: 0,
                    center_id: null,
                },
            ],
        });

        const rating = balanceRating(player, 'scout');

        expect(rating).toBeCloseTo(13.59 + 3);
    });

    it('takes a player with no ratings at all as average', () => {
        const player = makePlayer();

        const rating = balanceRating(player, 'heavy');

        expect(rating).toBe(14.86);
    });
});
