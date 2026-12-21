import { describe, expect, it } from 'vite-plus/test';
import type {
    LastPlayed,
    Player,
    Position,
    PositionLock,
    PlayerRating,
} from '@/types';
import { BENCH, PLAYER_POOL, gametypes, playerInSlot } from './board';
import { matchmake, shuffleTeams, teamBalance } from './matchmaker';
import type { MatchmakeMode, TeamPickResult } from './matchmaker';
import { findPositionLock } from './position-locks';
import { createRng } from './random';
import { OVERALL_PRIOR, positionPriors } from './ratings';

const seeds = Array.from({ length: 25 }, (_, index) => index + 1);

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

function makePlayers(
    count: number,
    overrides: (id: number) => Partial<Player> = () => ({}),
): Player[] {
    return Array.from({ length: count }, (_, index) =>
        makePlayer(index + 1, overrides(index + 1)),
    );
}

function typedRating(position: Position, avgMvp: number): PlayerRating {
    return {
        position,
        avg_mvp: avgMvp,
        avg_accuracy: null,
        games: 0,
        center_id: null,
    };
}

function lockedTo(
    position: Position & PositionLock,
    avgMvp: number,
): Partial<Player> {
    return { modifier: position, positions: [typedRating(position, avgMvp)] };
}

/** Half of a match lock: the other half goes on the partner. */
function lockedWith(
    partnerId: number,
    modifier: PositionLock | null = null,
): Partial<Player> {
    return { match_lock: { partner_id: partnerId, modifier } };
}

function picked(result: TeamPickResult<Player>): Player[] {
    if (!result.ok) {
        throw new Error(`Expected teams, got: ${result.error}`);
    }

    return result.players;
}

function seatedIds(players: Player[]): number[] {
    return players
        .filter((player) => player.slot !== null)
        .map((player) => player.id)
        .sort((first, second) => first - second);
}

function positionOf(player: Player, gametype: string): Position | undefined {
    return player.slot === null
        ? undefined
        : gametypes[gametype].slots[player.slot];
}

function headToHead(seed: number) {
    return {
        gametype: 'sm5-6v6',
        mode: 'head-to-head' as const,
        lastPlayed: {},
        rng: createRng(seed),
    };
}

/** Whoever sits in the same slot on another team. */
function opponentOf(players: Player[], player: Player): Player | undefined {
    const seated = players.find((candidate) => candidate.id === player.id);

    return players.find(
        (other) =>
            other.id !== player.id &&
            seated?.slot !== null &&
            other.slot === seated?.slot,
    );
}

const modes: MatchmakeMode[] = ['head-to-head', 'team-totals'];

describe.each(modes)('matchmake (%s)', (mode) => {
    it('fills every team slot with a different player and sends the rest to the pool', () => {
        const players = makePlayers(14);

        const result = picked(
            matchmake(players, {
                gametype: 'sm5-6v6',
                mode,
                lastPlayed: {},
                rng: createRng(1),
            }),
        );

        const seated = ['red', 'blue'].flatMap((team) =>
            [0, 1, 2, 3, 4, 5].map(
                (slot) => playerInSlot(result, team, slot)?.id,
            ),
        );
        expect(new Set(seated).size).toBe(12);
        expect(seated).not.toContain(undefined);
        expect(
            result.filter((player) => player.zone === PLAYER_POOL),
        ).toHaveLength(2);
    });

    it('never seats a benched player and leaves the bench as it was', () => {
        const players = makePlayers(14, (id) =>
            id <= 2 ? { zone: BENCH } : {},
        );

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            );

            expect(result.slice(0, 2)).toEqual(players.slice(0, 2));
            expect(seatedIds(result)).toEqual(
                Array.from({ length: 12 }, (_, index) => index + 3),
            );
        }
    });

    it('reports too few players off the bench', () => {
        const players = makePlayers(12, (id) =>
            id === 1 ? { zone: BENCH } : {},
        );

        const result = matchmake(players, {
            gametype: 'sm5-6v6',
            mode,
            lastPlayed: {},
            rng: createRng(1),
        });

        expect(result).toEqual({
            ok: false,
            error: 'SM5 6v6 needs 12 players, but only 11 are not benched.',
        });
    });

    it('picks the same teams from the same seed', () => {
        const players = makePlayers(14, (id) => ({
            avg_mvp: 10 + id,
            games_played: 50,
        }));
        const options = {
            gametype: 'sm5-6v6',
            mode,
            lastPlayed: {},
        };

        const first = matchmake(players, { ...options, rng: createRng(42) });
        const second = matchmake(players, { ...options, rng: createRng(42) });

        expect(first).toEqual(second);
    });

    it('keeps every locked player in a position their lock allows', () => {
        const locks: (PositionLock | null)[] = [
            '3hit',
            '3hit',
            '1hit',
            '1hit',
            '1hit',
            'resupply',
            'resupply',
            'heavy',
            'scout',
            null,
            null,
            null,
            null,
        ];
        const players = makePlayers(13, (id) => ({
            modifier: locks[id - 1],
        }));

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            );

            for (const player of result) {
                const position = positionOf(player, 'sm5-6v6');
                const lock = findPositionLock(player.modifier);

                if (position !== undefined && lock !== undefined) {
                    expect(lock.positions).toContain(position);
                }
            }
        }
    });

    it('seats whoever has waited longest and sits out who played last', () => {
        const players = makePlayers(15);
        const lastPlayed: LastPlayed = { 1: 2, 2: 5, 3: 9, 4: 9 };

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed,
                    rng: createRng(seed),
                }),
            );

            expect(seatedIds(result)).toEqual([
                1, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15,
            ]);
        }
    });

    it('seats every VIP, even after they played the last game, but never a benched one', () => {
        const players = makePlayers(16, (id) => {
            if (id === 16) {
                return { vip: true, zone: BENCH };
            }

            return id <= 3 ? { vip: true } : {};
        });
        const lastPlayed: LastPlayed = { 1: 9, 2: 9, 3: 9, 4: 9, 5: 9, 6: 9 };

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed,
                    rng: createRng(seed),
                }),
            );

            expect(seatedIds(result)).toEqual([
                1, 2, 3, 7, 8, 9, 10, 11, 12, 13, 14, 15,
            ]);
            expect(result[15]).toEqual(players[15]);
        }
    });

    it('sits out the VIPs who played last when there are more VIPs than seats', () => {
        const players = makePlayers(15, (id) => ({ vip: id <= 14 }));
        const lastPlayed: LastPlayed = { 1: 9, 2: 9 };

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed,
                    rng: createRng(seed),
                }),
            );

            expect(seatedIds(result)).toEqual([
                3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14,
            ]);
        }
    });

    it('seats a match-locked pair against each other, however far apart they are', () => {
        const players = makePlayers(12, (id) => {
            if (id === 3) {
                return { ...lockedWith(9), avg_mvp: 25, games_played: 200 };
            }

            if (id === 9) {
                return { ...lockedWith(3), avg_mvp: 5, games_played: 200 };
            }

            return { avg_mvp: 15, games_played: 200 };
        });

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            );
            const [first, second] = [result[2], result[8]];

            expect(first.slot).not.toBeNull();
            expect(first.slot).toBe(second.slot);
            expect(first.zone).not.toBe(second.zone);
        }
    });

    it('keeps a match-locked pair where their match lock and their own locks allow', () => {
        const players = makePlayers(12, (id) => {
            if (id === 3) {
                return { ...lockedWith(9, '3hit'), modifier: 'heavy' };
            }

            return id === 9 ? lockedWith(3, '3hit') : {};
        });

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            );

            expect(positionOf(result[2], 'sm5-6v6')).toBe('heavy');
            expect(positionOf(result[8], 'sm5-6v6')).toBe('heavy');
        }
    });

    it('seats a match-locked pair when either of them is due a game', () => {
        const players = makePlayers(14, (id) => {
            if (id === 1) {
                return lockedWith(2);
            }

            return id === 2 ? lockedWith(1) : {};
        });
        const lastPlayed: LastPlayed = { 1: 9, 3: 5, 4: 5 };

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed,
                    rng: createRng(seed),
                }),
            );

            expect(seatedIds(result)).toEqual([
                1, 2, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14,
            ]);
        }
    });

    it('sits a match-locked pair out together when both played last', () => {
        const players = makePlayers(14, (id) => {
            if (id === 1) {
                return lockedWith(2);
            }

            return id === 2 ? lockedWith(1) : {};
        });
        const lastPlayed: LastPlayed = { 1: 9, 2: 9 };

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed,
                    rng: createRng(seed),
                }),
            );

            expect(seatedIds(result)).toEqual([
                3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14,
            ]);
        }
    });

    it('gives the last seat taken alone to a match-locked pair who need two', () => {
        const players = makePlayers(13, (id) => {
            if (id === 12) {
                return lockedWith(13);
            }

            return id === 13 ? lockedWith(12) : {};
        });
        const lastPlayed: LastPlayed = { 11: 5, 12: 9, 13: 9 };

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed,
                    rng: createRng(seed),
                }),
            );

            expect(seatedIds(result)).toEqual([
                1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 12, 13,
            ]);
        }
    });

    it('lets a player play alone when their match-locked partner is benched', () => {
        const players = makePlayers(14, (id) => {
            if (id === 1) {
                return lockedWith(2);
            }

            return id === 2 ? { ...lockedWith(1), zone: BENCH } : {};
        });
        const lastPlayed: LastPlayed = { 3: 9 };

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed,
                    rng: createRng(seed),
                }),
            );

            expect(seatedIds(result)).toEqual([
                1, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14,
            ]);
        }
    });

    it('ignores a match lock whose position locks leave nowhere both can play', () => {
        const players = makePlayers(12, (id) => {
            if (id === 1) {
                return { ...lockedWith(2), modifier: 'commander' };
            }

            return id === 2 ? { ...lockedWith(1), modifier: 'medic' } : {};
        });

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            );

            expect(positionOf(result[0], 'sm5-6v6')).toBe('commander');
            expect(positionOf(result[1], 'sm5-6v6')).toBe('medic');
        }
    });

    it('passes over a player whose lock no free slot allows, for the next in line', () => {
        const players = makePlayers(13, (id) =>
            id <= 3 ? { modifier: 'commander' } : {},
        );
        const playedLastGame: LastPlayed = Object.fromEntries(
            players.slice(3).map((player) => [player.id, 5]),
        );

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed: playedLastGame,
                    rng: createRng(seed),
                }),
            );

            const sittingOut = result.filter(
                (player) => player.zone === PLAYER_POOL,
            );
            expect(sittingOut).toHaveLength(1);
            expect(sittingOut[0].modifier).toBe('commander');
        }
    });

    it('reports locks that leave a slot nobody can fill', () => {
        const players = makePlayers(10, (id) =>
            id <= 8 ? { modifier: 'commander' } : {},
        );

        const result = matchmake(players, {
            gametype: 'sm5-5v5',
            mode,
            lastPlayed: {},
            rng: createRng(1),
        });

        expect(result).toEqual({
            ok: false,
            error: 'Position locks leave 6 slots that nobody can fill. Change a lock or add players.',
        });
    });

    it('splits each matchup between the teams so the totals end up closest', () => {
        const players = [
            makePlayer(1, lockedTo('commander', 20)),
            makePlayer(2, lockedTo('commander', 10)),
            makePlayer(3, lockedTo('heavy', 15)),
            makePlayer(4, lockedTo('heavy', 14)),
            makePlayer(5, lockedTo('scout', 13)),
            makePlayer(6, lockedTo('scout', 12)),
            makePlayer(7, lockedTo('ammo', 16)),
            makePlayer(8, lockedTo('ammo', 11)),
            makePlayer(9, lockedTo('medic', 17)),
            makePlayer(10, lockedTo('medic', 15)),
        ];

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-5v5',
                    mode,
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            );

            expect(teamBalance(result, 'sm5-5v5')?.gap).toBeCloseTo(1);
        }
    });

    it('balances far better than random teams', () => {
        const players = makePlayers(12, (id) => ({
            avg_mvp: 6 + id * 2,
            games_played: 200,
        }));
        const gapAfter = (result: TeamPickResult<Player>): number =>
            teamBalance(picked(result), 'sm5-6v6')?.gap ?? Infinity;

        const matchmadeGaps = seeds.map((seed) =>
            gapAfter(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode,
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            ),
        );
        const shuffledGaps = seeds.map((seed) =>
            gapAfter(
                shuffleTeams(players, {
                    gametype: 'sm5-6v6',
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            ),
        );

        expect(Math.max(...matchmadeGaps)).toBeLessThan(1);
        expect(Math.max(...shuffledGaps)).toBeGreaterThan(5);
    });
});

describe('matchmake (team-totals)', () => {
    it('deals positions at random, not by where a player rates best', () => {
        const everyoneElse = [
            9.3, 11.8, 12.4, 14.1, 15.6, 16.2, 17.9, 19.4, 21.7, 23.3, 25.8,
        ];
        const players = makePlayers(12, (id) =>
            id === 1
                ? {
                      positions: [
                          typedRating('commander', 30),
                          typedRating('heavy', 8),
                          typedRating('scout', 8),
                          typedRating('ammo', 8),
                          typedRating('medic', 8),
                      ],
                  }
                : { avg_mvp: everyoneElse[id - 2], games_played: 200 },
        );

        const positions = new Set(
            seeds.map((seed) => {
                const result = picked(
                    matchmake(players, {
                        gametype: 'sm5-6v6',
                        mode: 'team-totals',
                        lastPlayed: {},
                        rng: createRng(seed),
                    }),
                );

                return positionOf(result[0], 'sm5-6v6');
            }),
        );

        expect(positions.size).toBe(5);
    });

    it('puts rated scouts against each other and unrated scouts against each other', () => {
        const players = makePlayers(12, (id) => {
            if (id <= 2) {
                return lockedTo('scout', id === 1 ? 20 : 18);
            }

            if (id === 3) {
                return { modifier: 'scout', avg_mvp: 25, games_played: 200 };
            }

            return id === 4 ? { modifier: 'scout' } : {};
        });

        for (const seed of seeds) {
            const result = picked(
                matchmake(players, {
                    gametype: 'sm5-6v6',
                    mode: 'team-totals',
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            );

            expect(result[0].slot).toBe(result[1].slot);
            expect(result[2].slot).toBe(result[3].slot);
            expect(result[0].zone).not.toBe(result[1].zone);
        }
    });
});

describe('matchmake (head-to-head)', () => {
    const pairedStrengths = [
        8, 8.5, 12, 12.4, 16, 16.3, 20, 20.6, 24, 24.2, 28, 28.5,
    ];

    it('puts players of similar strength against each other', () => {
        const players = makePlayers(12, (id) => ({
            avg_mvp: pairedStrengths[id - 1],
            games_played: 200,
        }));

        for (const seed of seeds) {
            const result = picked(matchmake(players, headToHead(seed)));

            for (const player of result) {
                const partner =
                    player.id % 2 === 1 ? player.id + 1 : player.id - 1;

                expect(opponentOf(result, player)?.id).toBe(partner);
            }
        }
    });

    it('deals each pair a random position', () => {
        const players = makePlayers(12, (id) => ({
            avg_mvp: pairedStrengths[id - 1],
            games_played: 200,
        }));

        const positions = new Set(
            seeds.map((seed) =>
                positionOf(
                    picked(matchmake(players, headToHead(seed)))[0],
                    'sm5-6v6',
                ),
            ),
        );

        expect(positions.size).toBe(5);
    });

    it('deals pairs positions where they are within 2 MVP of each other', () => {
        const positions: Position[] = [
            'commander',
            'heavy',
            'scout',
            'ammo',
            'medic',
        ];
        const levels = [-10, -5, 0, 5, 10, 15];
        const players = makePlayers(12, (id) => {
            const pair = Math.floor((id - 1) / 2);
            const weakSpot = positions[pair % positions.length];

            return {
                positions: positions.map((position) =>
                    typedRating(
                        position,
                        positionPriors[position] +
                            levels[pair] +
                            (id % 2 === 0 && position === weakSpot ? 6 : 0),
                    ),
                ),
            };
        });

        for (const seed of seeds) {
            const result = picked(matchmake(players, headToHead(seed)));

            expect(
                teamBalance(result, 'sm5-6v6')?.widestMatchup.gap,
            ).toBeLessThanOrEqual(2);
        }
    });

    it('puts players with no ratings against each other, and the odd one out against the most average player', () => {
        // An odd number of above-average players, so sorting by strength alone would split the guests up.
        const others = [-12, -10, -8, 6, 8, 10, 12, 14];
        const players = makePlayers(12, (id) => {
            if (id <= 3) {
                return {};
            }

            return {
                avg_mvp: OVERALL_PRIOR + (id === 4 ? 0 : others[id - 5]),
                games_played: 200,
            };
        });

        for (const seed of seeds) {
            const result = picked(matchmake(players, headToHead(seed)));
            const guestOpponents = result
                .slice(0, 3)
                .map((guest) => opponentOf(result, guest)?.id);

            expect(guestOpponents.filter((id) => id === 4)).toHaveLength(1);
            expect(
                guestOpponents.filter((id) => id !== undefined && id <= 3),
            ).toHaveLength(2);
        }
    });

    it('lets players of similar strength trade opponents from one Matchmake to the next', () => {
        const strengths = [
            15, 15.1, 15.2, 15.3, 5, 5.4, 9, 9.3, 21, 21.5, 26, 26.2,
        ];
        const players = makePlayers(12, (id) => ({
            avg_mvp: strengths[id - 1],
            games_played: 200,
        }));

        const opponents = new Set(
            seeds.map(
                (seed) =>
                    opponentOf(
                        picked(matchmake(players, headToHead(seed))),
                        players[0],
                    )?.id,
            ),
        );

        expect(opponents.size).toBeGreaterThan(1);
        expect(
            [...opponents].every((id) => id === 2 || id === 3 || id === 4),
        ).toBe(true);
    });
});

describe('shuffleTeams', () => {
    it('seats whoever has waited longest, within their locks, and never the bench', () => {
        const players = makePlayers(16, (id) => {
            if (id === 16) {
                return { zone: BENCH };
            }

            return id <= 4 ? { modifier: '1hit' } : {};
        });
        const lastPlayed: LastPlayed = { 5: 7, 6: 7, 7: 7 };

        for (const seed of seeds) {
            const result = picked(
                shuffleTeams(players, {
                    gametype: 'sm5-6v6',
                    lastPlayed,
                    rng: createRng(seed),
                }),
            );

            expect(seatedIds(result)).toEqual([
                1, 2, 3, 4, 8, 9, 10, 11, 12, 13, 14, 15,
            ]);
            expect(result[15]).toEqual(players[15]);

            for (const player of result.slice(0, 4)) {
                expect(['scout', 'ammo', 'medic']).toContain(
                    positionOf(player, 'sm5-6v6'),
                );
            }
        }
    });
});

describe('shuffleTeams with a match lock', () => {
    it('seats the pair against each other where their match lock allows', () => {
        const players = makePlayers(12, (id) => {
            if (id === 5) {
                return lockedWith(6, 'medic');
            }

            return id === 6 ? lockedWith(5, 'medic') : {};
        });

        for (const seed of seeds) {
            const result = picked(
                shuffleTeams(players, {
                    gametype: 'sm5-6v6',
                    lastPlayed: {},
                    rng: createRng(seed),
                }),
            );
            const [first, second] = [result[4], result[5]];

            expect(positionOf(first, 'sm5-6v6')).toBe('medic');
            expect(first.slot).toBe(second.slot);
            expect(first.zone).not.toBe(second.zone);
        }
    });
});

describe('shuffleTeams with a VIP', () => {
    it('seats the VIP even though they played the last game', () => {
        const players = makePlayers(13, (id) => ({ vip: id === 1 }));

        for (const seed of seeds) {
            const result = picked(
                shuffleTeams(players, {
                    gametype: 'sm5-6v6',
                    lastPlayed: { 1: 9 },
                    rng: createRng(seed),
                }),
            );

            expect(seatedIds(result)).toContain(1);
        }
    });
});

describe('teamBalance', () => {
    it('is null until every slot is filled', () => {
        const players = makePlayers(9, (id) => ({
            zone: id <= 5 ? 'red' : 'blue',
            slot: (id - 1) % 5,
        }));

        const balance = teamBalance(players, 'sm5-5v5');

        expect(balance).toBeNull();
    });

    it('totals each team and finds the most lopsided matchup', () => {
        const positions: Position[] = [
            'commander',
            'heavy',
            'scout',
            'ammo',
            'medic',
        ];
        const players = makePlayers(10, (id) => {
            const slot = (id - 1) % 5;

            return {
                zone: id <= 5 ? 'red' : 'blue',
                slot,
                positions: [
                    typedRating(positions[slot], id === 1 ? 24 : 15 + slot),
                ],
            };
        });

        const balance = teamBalance(players, 'sm5-5v5');

        expect(balance).toEqual({
            totals: [
                { team: 'red', total: 24 + 16 + 17 + 18 + 19 },
                { team: 'blue', total: 15 + 16 + 17 + 18 + 19 },
            ],
            gap: 9,
            widestMatchup: { position: 'commander', gap: 9 },
        });
    });
});
