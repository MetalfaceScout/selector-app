import type { LastPlayed, Player, Position } from '@/types';
import { BENCH, PLAYER_POOL, gametypes, playerInSlot } from './board';
import type { GametypeFormat, Placement } from './board';
import { matchPartner, matchPositions } from './match-locks';
import { findPositionLock } from './position-locks';
import { shuffled } from './random';
import type { Rng } from './random';
import {
    balanceRating,
    hasNoRatings,
    playerForm,
    positionRating,
} from './ratings';

/**
 * Which matchmaker picks the teams. Saved per user, and the values must
 * match `App\MatchmakeMode` on the server.
 *
 * - `head-to-head` (the default): players of similar strength face each
 *   other, each pair is dealt a random position, and the pairs are split so
 *   the team totals are close.
 * - `team-totals`: positions are dealt at random and the teams are balanced
 *   on their totals alone, so who faces whom varies more.
 */
export type MatchmakeMode = 'head-to-head' | 'team-totals';

/**
 * How close counts as close enough, in MVP points, and how hard to look.
 */
export const matchmakerSettings = {
    /** Team totals this close count as even. */
    evenTeams: 1,
    /** Head-to-head: opponents this close at their position are a fair matchup. */
    closeMatchup: 2,
    /**
     * Head-to-head: each player's strength is nudged at random by up to this
     * much before pairing, so players of similar strength trade opponents
     * from one Matchmake to the next.
     */
    strengthJitter: 1,
    /** Give up dealing again after this many deals and keep the best one seen. */
    maxDeals: 200,
};

export type TeamPickOptions = {
    gametype: string;
    lastPlayed: LastPlayed;
    rng: Rng;
};

export type MatchmakeOptions = TeamPickOptions & {
    mode: MatchmakeMode;
};

/**
 * The whole board with new placements, or why no lineup could be made. On
 * failure the caller leaves the board as it was.
 */
export type TeamPickResult<TPlayer extends Player> =
    | { ok: true; players: TPlayer[] }
    | { ok: false; error: string };

/**
 * One slot index across every team: the players who face each other there.
 */
type Matchup = {
    slot: number;
    position: Position;
    players: Player[];
};

/**
 * Two players locked to face each other, and the positions they can both
 * play there.
 */
type LockedPair = {
    players: [Player, Player];
    positions: Position[];
};

/**
 * Who plays. Each locked pair fills a whole slot, one of them on each team;
 * everyone else fills the seats left over.
 */
type Lineup = {
    pairs: LockedPair[];
    singles: Player[];
};

/** A player, or a locked pair, waiting their turn to play. */
type PlayingUnit = {
    players: Player[];
    pair: LockedPair | null;
};

type Seating = {
    seats: Map<number, Placement>;
    /** How far apart the strongest and weakest team totals are. */
    teamGap: number;
    /** The largest rating gap between players who face each other. */
    widestMatchup: number;
};

/**
 * Pick balanced teams with the chosen matchmaker (see MatchmakeMode).
 *
 * Both modes choose who plays the same way: VIPs, then whoever has waited
 * longest tonight (see chooseWhoPlays). Match-locked pairs play or sit out
 * together and always face each other. Benched players are never moved, and
 * players who sit out go to the pool.
 */
export function matchmake<TPlayer extends Player>(
    players: TPlayer[],
    options: MatchmakeOptions,
): TeamPickResult<TPlayer> {
    const format = gametypes[options.gametype];
    const lineup = chooseWhoPlays(players, format, options);

    if (typeof lineup === 'string') {
        return { ok: false, error: lineup };
    }

    const seating =
        options.mode === 'head-to-head'
            ? headToHeadSeating(lineup, format, options.rng)
            : teamTotalsSeating(lineup, format, options.rng);

    return { ok: true, players: applySeating(players, seating.seats) };
}

/**
 * Random teams: the same choice of who plays, positions within locks and
 * match-locked pairs facing each other, but no balancing.
 */
export function shuffleTeams<TPlayer extends Player>(
    players: TPlayer[],
    options: TeamPickOptions,
): TeamPickResult<TPlayer> {
    const format = gametypes[options.gametype];
    const lineup = chooseWhoPlays(players, format, options);

    if (typeof lineup === 'string') {
        return { ok: false, error: lineup };
    }

    const locked = dealLockedPairs(lineup, format, options.rng);
    const byPosition = assignPositions(
        lineup.singles,
        format,
        locked.freeSlots,
        options.rng,
    );
    const matchups = [
        ...locked.matchups,
        ...toMatchups(
            byPosition,
            format,
            locked.freeSlots,
            options.rng,
            (group) => shuffled(group, options.rng),
        ),
    ];
    const sides = matchups.map(() =>
        shuffled(teamIndexes(format), options.rng),
    );

    return {
        ok: true,
        players: applySeating(
            players,
            seat(matchups, sides, format, options.rng),
        ),
    };
}

/**
 * Pick who plays: everyone off the bench, VIPs first, then longest wait
 * first. A player who has not played tonight has waited longest; ties are
 * broken at random. VIPs are travellers who play every game, so only when
 * there are more of them than seats does one of them sit out, again by wait.
 *
 * A match-locked pair waits as one: they are a VIP if either is, and have
 * waited as long as whichever of them waited longer. They need two seats, so
 * when one seat is left and only pairs are waiting, the last player chosen on
 * their own gives it up to the next pair.
 *
 * A player whose lock no free seat allows is passed over for the next in
 * line, so one lock cannot stop the game. Returns an error message when
 * there are not enough players, or the locks leave a seat nobody can fill.
 */
function chooseWhoPlays(
    players: Player[],
    format: GametypeFormat,
    { lastPlayed, rng }: TeamPickOptions,
): Lineup | string {
    const slots = [...format.slots.keys()];
    const seatCount = slotSeats(slots, format).length;
    const available = players.filter((player) => player.zone !== BENCH);

    if (available.length < seatCount) {
        return `${format.label} needs ${seatCount} players, but only ${available.length} are not benched.`;
    }

    const isVip = (unit: PlayingUnit): number =>
        Number(unit.players.some((player) => player.vip));
    const waitedSince = (unit: PlayingUnit): number =>
        Math.min(...unit.players.map((player) => lastPlayed[player.id] ?? 0));
    const queue = shuffled(playingUnits(available), rng).sort(
        (first, second) =>
            isVip(second) - isVip(first) ||
            waitedSince(first) - waitedSince(second),
    );
    let lineup: Lineup = { pairs: [], singles: [] };
    const pairsPassedOver: LockedPair[] = [];

    for (const unit of queue) {
        if (lineupSize(lineup) === seatCount) {
            break;
        }

        const withUnit: Lineup =
            unit.pair === null
                ? { ...lineup, singles: [...lineup.singles, ...unit.players] }
                : { ...lineup, pairs: [...lineup.pairs, unit.pair] };

        if (
            lineupSize(withUnit) <= seatCount &&
            canSeatLineup(withUnit, slots, format)
        ) {
            lineup = withUnit;
        } else if (unit.pair !== null) {
            pairsPassedOver.push(unit.pair);
        }
    }

    if (lineupSize(lineup) === seatCount - 1 && lineup.singles.length > 0) {
        const withoutLastSingle = {
            ...lineup,
            singles: lineup.singles.slice(0, -1),
        };
        const pair = pairsPassedOver.find((waiting) =>
            canSeatLineup(
                {
                    ...withoutLastSingle,
                    pairs: [...withoutLastSingle.pairs, waiting],
                },
                slots,
                format,
            ),
        );

        if (pair !== undefined) {
            lineup = {
                ...withoutLastSingle,
                pairs: [...withoutLastSingle.pairs, pair],
            };
        }
    }

    const unfilled = seatCount - lineupSize(lineup);

    if (unfilled > 0) {
        return `Position locks leave ${unfilled} ${unfilled === 1 ? 'slot' : 'slots'} that nobody can fill. Change a lock or add players.`;
    }

    return lineup;
}

/**
 * Who waits together: each match-locked pair who are both off the bench, and
 * everyone else on their own. A pair whose locks leave no position they can
 * both play is treated as two players, so neither of them is stuck sitting
 * out; the player editor warns about it.
 */
function playingUnits(available: Player[]): PlayingUnit[] {
    return available.flatMap((player): PlayingUnit[] => {
        const partner = matchPartner(available, player);
        const positions =
            partner === undefined ? [] : matchPositions(player, partner);

        if (partner === undefined || positions.length === 0) {
            return [{ players: [player], pair: null }];
        }

        return player.id < partner.id
            ? [
                  {
                      players: [player, partner],
                      pair: { players: [player, partner], positions },
                  },
              ]
            : [];
    });
}

function lineupSize({ pairs, singles }: Lineup): number {
    return pairs.length * 2 + singles.length;
}

/**
 * Whether the lineup fits the given slots: each locked pair in a whole slot
 * of a position both can play, and everyone else in a seat their own lock
 * allows. Slots of the same position are alike, so each pair only tries one
 * slot per position.
 */
function canSeatLineup(
    { pairs, singles }: Lineup,
    slots: number[],
    format: GametypeFormat,
): boolean {
    if (pairs.length === 0) {
        return canSeatEveryone(singles, slotSeats(slots, format));
    }

    const [pair, ...otherPairs] = pairs;
    const firstSlotOfEachPosition = slots.filter(
        (slot, index) =>
            slots.findIndex(
                (other) => format.slots[other] === format.slots[slot],
            ) === index,
    );

    return firstSlotOfEachPosition.some(
        (slot) =>
            pair.positions.includes(format.slots[slot]) &&
            canSeatLineup(
                { pairs: otherPairs, singles },
                slots.filter((other) => other !== slot),
                format,
            ),
    );
}

/**
 * Deal each locked pair a random free slot at a position both can play,
 * skipping any slot that would leave the rest of the lineup nowhere to go.
 * Returns the pairs' matchups and the slots left for everyone else.
 */
function dealLockedPairs(
    lineup: Lineup,
    format: GametypeFormat,
    rng: Rng,
): { matchups: Matchup[]; freeSlots: number[] } {
    let freeSlots = [...format.slots.keys()];
    const pairs = shuffled(lineup.pairs, rng);
    const matchups: Matchup[] = [];

    pairs.forEach((pair, index) => {
        const slot = shuffled(freeSlots, rng).find(
            (candidate) =>
                pair.positions.includes(format.slots[candidate]) &&
                canSeatLineup(
                    { pairs: pairs.slice(index + 1), singles: lineup.singles },
                    freeSlots.filter((other) => other !== candidate),
                    format,
                ),
        );

        if (slot === undefined) {
            throw new Error(
                'chooseWhoPlays only passes lineups that can be seated.',
            );
        }

        matchups.push({
            slot,
            position: format.slots[slot],
            players: [...pair.players],
        });
        freeSlots = freeSlots.filter((other) => other !== slot);
    });

    return { matchups, freeSlots };
}

/**
 * Head-to-head: pair players of similar strength to face each other, deal
 * each pair a random slot, and split the pairs between the teams for the
 * closest totals. Deal again while a matchup is wider than closeMatchup or
 * the teams are further apart than evenTeams; after too many deals, keep the
 * closest one seen.
 *
 * Strengths are nudged once, before the first deal (see strengthJitter), so
 * the pairs stay the same and only their positions are dealt again. When no
 * deal fits (one player far stronger than everyone else, say), the closest
 * may put that player at one of their weaker positions. That is deliberate:
 * it gives their opponent a fairer game.
 */
function headToHeadSeating(
    lineup: Lineup,
    format: GametypeFormat,
    rng: Rng,
): Seating {
    const strength = new Map(
        lineup.singles.map((player) => [
            player.id,
            playerForm(player) +
                (rng() * 2 - 1) * matchmakerSettings.strengthJitter,
        ]),
    );

    return bestDeal(
        () => {
            const locked = dealLockedPairs(lineup, format, rng);

            return splitMatchups(
                [
                    ...locked.matchups,
                    ...pairBySimilarStrength(
                        lineup.singles,
                        format,
                        locked.freeSlots,
                        strength,
                        rng,
                    ),
                ],
                format,
                rng,
            );
        },
        ({ widestMatchup, teamGap }) => [
            Math.max(0, widestMatchup - matchmakerSettings.closeMatchup),
            Math.max(0, teamGap - matchmakerSettings.evenTeams),
        ],
    );
}

/**
 * Team totals: deal positions at random, pair each position's players
 * strongest with strongest, and split the pairs between the teams for the
 * closest totals. If even the best split leaves the teams further apart than
 * evenTeams, deal again; after too many deals, keep the closest one seen.
 *
 * Positions are never chosen for balance: keeping only the most balanced
 * deal would quietly push strong players into their weakest positions.
 */
function teamTotalsSeating(
    lineup: Lineup,
    format: GametypeFormat,
    rng: Rng,
): Seating {
    return bestDeal(
        () => {
            const locked = dealLockedPairs(lineup, format, rng);
            const byPosition = assignPositions(
                lineup.singles,
                format,
                locked.freeSlots,
                rng,
            );
            const matchups = toMatchups(
                byPosition,
                format,
                locked.freeSlots,
                rng,
                (group, position) => strongestFirst(group, position, rng),
            );

            return splitMatchups(
                [...locked.matchups, ...matchups],
                format,
                rng,
            );
        },
        ({ teamGap }) => [Math.max(0, teamGap - matchmakerSettings.evenTeams)],
    );
}

/**
 * Deal until a seating is good enough, or keep the best of maxDeals deals.
 *
 * `shortfall` says how far a seating misses each goal, most important goal
 * first; all zeros is good enough. Seatings are compared goal by goal.
 */
function bestDeal(
    deal: () => Seating,
    shortfall: (seating: Seating) => number[],
): Seating {
    let best = deal();
    let bestShortfall = shortfall(best);

    for (
        let dealt = 1;
        dealt < matchmakerSettings.maxDeals &&
        bestShortfall.some((miss) => miss > 0);
        dealt++
    ) {
        const seating = deal();
        const missed = shortfall(seating);

        if (missesLess(missed, bestShortfall)) {
            best = seating;
            bestShortfall = missed;
        }
    }

    return best;
}

function missesLess(first: number[], second: number[]): boolean {
    const goal = first.findIndex((miss, index) => miss !== second[index]);

    return goal !== -1 && first[goal] < second[goal];
}

/**
 * Group players of similar strength to face each other, one per team, each
 * group in a random one of the given slots that all of them can play.
 *
 * Players with no ratings at all go first and face each other; one left
 * over faces whoever is closest to average. Then, strongest first, each
 * player takes a random free slot and the players nearest them in strength
 * who can play it. A slot or an opponent is only taken if everyone left can
 * still be seated, so position locks are always kept.
 */
function pairBySimilarStrength(
    lineup: Player[],
    format: GametypeFormat,
    slots: number[],
    strength: Map<number, number>,
    rng: Rng,
): Matchup[] {
    const teamCount = format.teams.length;
    const strengthOf = (player: Player): number => strength.get(player.id) ?? 0;
    const distance = (from: Player, to: Player): number =>
        hasNoRatings(from) && hasNoRatings(to)
            ? 0
            : Math.abs(strengthOf(from) - strengthOf(to));
    const seatsIn = (slots: number[], extra: number, position: Position) => [
        ...slots.flatMap((slot) =>
            Array<Position>(teamCount).fill(format.slots[slot]),
        ),
        ...Array<Position>(extra).fill(position),
    ];

    let waiting = [
        ...shuffled(lineup.filter(hasNoRatings), rng),
        ...shuffled(
            lineup.filter((player) => !hasNoRatings(player)),
            rng,
        ).sort((first, second) => strengthOf(second) - strengthOf(first)),
    ];
    let freeSlots = [...slots];
    const matchups: Matchup[] = [];

    while (waiting.length > 0) {
        const [first, ...others] = waiting;
        const slot = shuffled(freeSlots, rng).find((candidate) => {
            const position = format.slots[candidate];
            const otherSlots = freeSlots.filter((other) => other !== candidate);

            return (
                canPlay(first, position) &&
                canSeatEveryone(
                    others,
                    seatsIn(otherSlots, teamCount - 1, position),
                )
            );
        });

        if (slot === undefined) {
            throw new Error(
                'chooseWhoPlays only passes players who can all be seated.',
            );
        }

        const position = format.slots[slot];
        const otherSlots = freeSlots.filter((other) => other !== slot);
        const group = [first];
        let rest = others;

        while (group.length < teamCount) {
            const stillToSeat = teamCount - group.length - 1;
            const opponent = [...rest]
                .sort((one, two) => distance(first, one) - distance(first, two))
                .find(
                    (candidate) =>
                        canPlay(candidate, position) &&
                        canSeatEveryone(
                            rest.filter((other) => other !== candidate),
                            seatsIn(otherSlots, stillToSeat, position),
                        ),
                );

            if (opponent === undefined) {
                throw new Error('A slot is only taken when it can be filled.');
            }

            group.push(opponent);
            rest = rest.filter((other) => other !== opponent);
        }

        matchups.push({ slot, position, players: group });
        freeSlots = otherSlots;
        waiting = rest;
    }

    return matchups;
}

/**
 * Split each matchup's players between the teams for the closest totals.
 */
function splitMatchups(
    matchups: Matchup[],
    format: GametypeFormat,
    rng: Rng,
): Seating {
    const ratings = matchups.map((matchup) =>
        matchup.players.map((player) =>
            balanceRating(player, matchup.position),
        ),
    );
    const sides = closestSides(ratings, format.teams.length);

    return {
        seats: seat(matchups, sides.order, format, rng),
        teamGap: sides.gap,
        widestMatchup: Math.max(
            ...ratings.map((group) => Math.max(...group) - Math.min(...group)),
        ),
    };
}

/**
 * Deal every player a seat in the given slots at random, within their lock.
 * Each player in turn takes a random free seat, skipping any seat that would
 * leave a later player with nowhere to go.
 */
function assignPositions(
    players: Player[],
    format: GametypeFormat,
    slots: number[],
    rng: Rng,
): Map<Position, Player[]> {
    let freeSeats = slotSeats(slots, format);
    const order = shuffled(players, rng);
    const byPosition = new Map<Position, Player[]>();

    order.forEach((player, index) => {
        const playersAfter = order.slice(index + 1);
        const seatIndex = shuffled([...freeSeats.keys()], rng).find(
            (candidate) =>
                canPlay(player, freeSeats[candidate]) &&
                canSeatEveryone(playersAfter, without(freeSeats, candidate)),
        );

        if (seatIndex === undefined) {
            throw new Error(
                'chooseWhoPlays only passes players who can all be seated.',
            );
        }

        const position = freeSeats[seatIndex];
        freeSeats = without(freeSeats, seatIndex);
        byPosition.set(position, [...(byPosition.get(position) ?? []), player]);
    });

    return byPosition;
}

/**
 * Split each position's players into matchups, one per given slot of that
 * position, in the order `arrange` puts them.
 */
function toMatchups(
    byPosition: Map<Position, Player[]>,
    format: GametypeFormat,
    slots: number[],
    rng: Rng,
    arrange: (group: Player[], position: Position) => Player[],
): Matchup[] {
    const teamCount = format.teams.length;

    return [...byPosition].flatMap(([position, group]) => {
        const arranged = arrange(group, position);
        const positionSlots = shuffled(
            slots.filter((slot) => format.slots[slot] === position),
            rng,
        );

        return positionSlots.map((slot, index) => ({
            slot,
            position,
            players: arranged.slice(index * teamCount, (index + 1) * teamCount),
        }));
    });
}

/**
 * Strongest first, rated players before unrated ones, so pairing neighbours
 * puts unknowns against unknowns (matchmaking.md). Ties fall at random.
 */
function strongestFirst(
    group: Player[],
    position: Position,
    rng: Rng,
): Player[] {
    const byRating = shuffled(group, rng).sort(
        (first, second) =>
            balanceRating(second, position) - balanceRating(first, position),
    );

    return [
        ...byRating.filter(
            (player) => positionRating(player, position) !== null,
        ),
        ...byRating.filter(
            (player) => positionRating(player, position) === null,
        ),
    ];
}

/**
 * Try every way of giving each matchup's players to the teams and keep the
 * one whose team totals are closest. `order[matchup][team]` is the index of
 * the player in that matchup who joins that team.
 */
function closestSides(
    ratings: number[][],
    teamCount: number,
): { order: number[][]; gap: number } {
    const arrangements = permutations(teamCount);
    let best = { order: [] as number[][], gap: Infinity };

    const visit = (order: number[][]): void => {
        if (order.length === ratings.length) {
            const totals = Array.from({ length: teamCount }, (_, team) =>
                order.reduce(
                    (sum, members, matchup) =>
                        sum + ratings[matchup][members[team]],
                    0,
                ),
            );
            const gap = Math.max(...totals) - Math.min(...totals);

            if (gap < best.gap) {
                best = { order, gap };
            }

            return;
        }

        for (const arrangement of arrangements) {
            visit([...order, arrangement]);
        }
    };

    visit([]);

    return best;
}

/**
 * Turn matchups and sides into seats. Team colours are dealt at random, so
 * neither colour is favoured when two splits are equally close.
 */
function seat(
    matchups: Matchup[],
    sides: number[][],
    format: GametypeFormat,
    rng: Rng,
): Map<number, Placement> {
    const teams = shuffled(format.teams, rng);
    const seats = new Map<number, Placement>();

    matchups.forEach((matchup, index) => {
        sides[index].forEach((member, team) => {
            seats.set(matchup.players[member].id, {
                zone: teams[team],
                slot: matchup.slot,
            });
        });
    });

    return seats;
}

/**
 * Seat the lineup, send everyone else who is not benched to the pool, and
 * leave benched players where they are.
 */
function applySeating<TPlayer extends Player>(
    players: TPlayer[],
    seats: Map<number, Placement>,
): TPlayer[] {
    return players.map((player) => {
        const placement = seats.get(player.id);

        if (placement !== undefined) {
            return { ...player, ...placement };
        }

        return player.zone === BENCH
            ? player
            : { ...player, zone: PLAYER_POOL, slot: null };
    });
}

/**
 * Whether each player can have a seat of a position their lock allows, one
 * player per seat. Players without a lock fit any seat, so only the locked
 * ones need the full search (a bipartite matching by augmenting paths).
 */
export function canSeatEveryone(players: Player[], seats: Position[]): boolean {
    if (players.length > seats.length) {
        return false;
    }

    if (players.every((player) => player.modifier === null)) {
        return true;
    }

    const seatHolders: (number | undefined)[] = seats.map(() => undefined);

    const place = (playerIndex: number, tried: Set<number>): boolean => {
        for (const [seatIndex, position] of seats.entries()) {
            if (
                tried.has(seatIndex) ||
                !canPlay(players[playerIndex], position)
            ) {
                continue;
            }

            tried.add(seatIndex);
            const holder = seatHolders[seatIndex];

            if (holder === undefined || place(holder, tried)) {
                seatHolders[seatIndex] = playerIndex;

                return true;
            }
        }

        return false;
    };

    return players.every((_, playerIndex) => place(playerIndex, new Set()));
}

function canPlay(player: Player, position: Position): boolean {
    const lock = findPositionLock(player.modifier);

    return lock === undefined || lock.positions.includes(position);
}

/**
 * Every seat in the given slots by position, one per team: across all of
 * 6v6's slots, two Commander seats and four Scout seats, among others.
 */
function slotSeats(slots: number[], format: GametypeFormat): Position[] {
    return format.teams.flatMap(() => slots.map((slot) => format.slots[slot]));
}

function teamIndexes(format: GametypeFormat): number[] {
    return [...format.teams.keys()];
}

function without<T>(items: T[], index: number): T[] {
    return items.filter((_, other) => other !== index);
}

/**
 * Every order of 0..count-1: [[1, 0], [0, 1]] for two teams.
 */
function permutations(count: number): number[][] {
    if (count <= 1) {
        return [[...Array(count).keys()]];
    }

    return permutations(count - 1).flatMap((shorter) =>
        Array.from({ length: count }, (_, at) => [
            ...shorter.slice(0, at),
            count - 1,
            ...shorter.slice(at),
        ]),
    );
}

export type TeamBalance = {
    /** Each team's estimated strength: the sum of its players' ratings. */
    totals: { team: string; total: number }[];
    /** How far apart the strongest and weakest teams are. */
    gap: number;
    /** The most lopsided head-to-head. */
    widestMatchup: { position: Position; gap: number };
};

/**
 * How even the teams on the board are, by the same ratings the matchmaker
 * balances with. Null until every slot is filled, because a part-filled
 * team's total says nothing about the game.
 */
export function teamBalance(
    players: Player[],
    gametype: string,
): TeamBalance | null {
    const format = gametypes[gametype];
    const matchups = format.slots.map((position, slot) =>
        format.teams.map((team) => {
            const player = playerInSlot(players, team, slot);

            return player === undefined
                ? undefined
                : balanceRating(player, position);
        }),
    );

    if (matchups.some((group) => group.includes(undefined))) {
        return null;
    }

    const ratings = matchups as number[][];
    const totals = format.teams.map((team, index) => ({
        team,
        total: ratings.reduce((sum, group) => sum + group[index], 0),
    }));
    const matchupGaps = ratings.map((group, slot) => ({
        position: format.slots[slot],
        gap: Math.max(...group) - Math.min(...group),
    }));

    return {
        totals,
        gap:
            Math.max(...totals.map(({ total }) => total)) -
            Math.min(...totals.map(({ total }) => total)),
        widestMatchup: matchupGaps.reduce((widest, matchup) =>
            matchup.gap > widest.gap ? matchup : widest,
        ),
    };
}
