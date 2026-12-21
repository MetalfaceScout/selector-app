import type { Player, Position, PositionLock } from '@/types';
import { findPositionLock } from './position-locks';

const everyPosition: Position[] = [
    'commander',
    'heavy',
    'scout',
    'ammo',
    'medic',
];

/**
 * What a player's card shows about their match lock: a letter shared with
 * their partner, so the operator can tell the pairs apart, and who that is.
 */
export type MatchLockBadge = {
    label: string;
    partner: string;
};

/**
 * Lock two players to face each other, the way the server does: both name
 * each other, their own position locks are cleared, and a lock either of them
 * had with someone else ends.
 */
export function lockMatch<TPlayer extends Player>(
    players: TPlayer[],
    playerId: number,
    partnerId: number,
    modifier: PositionLock | null,
): TPlayer[] {
    const leftBehind = new Set(
        players.flatMap((player) => {
            const formerPartner = player.match_lock?.partner_id;

            if (formerPartner === undefined) {
                return [];
            }

            return (player.id === playerId && formerPartner !== partnerId) ||
                (player.id === partnerId && formerPartner !== playerId)
                ? [formerPartner]
                : [];
        }),
    );

    return players.map((player) => {
        if (player.id === playerId) {
            return {
                ...player,
                modifier: null,
                match_lock: { partner_id: partnerId, modifier },
            };
        }

        if (player.id === partnerId) {
            return {
                ...player,
                modifier: null,
                match_lock: { partner_id: playerId, modifier },
            };
        }

        return leftBehind.has(player.id)
            ? { ...player, match_lock: null }
            : player;
    });
}

/**
 * End a player's match lock, for both players in it.
 */
export function unlockMatch<TPlayer extends Player>(
    players: TPlayer[],
    playerId: number,
): TPlayer[] {
    const partnerId = players.find((player) => player.id === playerId)
        ?.match_lock?.partner_id;

    return players.map((player) =>
        player.id === playerId || player.id === partnerId
            ? { ...player, match_lock: null }
            : player,
    );
}

/**
 * Undo a failed lock change: every player whose lock it changed gets their
 * old lock back, with the position lock it cleared, and any other change made
 * meanwhile survives.
 */
export function revertMatchLocks<TPlayer extends Player>(
    players: TPlayer[],
    before: Player[],
    after: Player[],
): TPlayer[] {
    return players.map((player) => {
        const original = before.find((other) => other.id === player.id);
        const changed = after.find((other) => other.id === player.id);

        if (
            original === undefined ||
            changed === undefined ||
            original.match_lock === changed.match_lock
        ) {
            return player;
        }

        return {
            ...player,
            match_lock: original.match_lock,
            modifier:
                original.modifier === changed.modifier
                    ? player.modifier
                    : original.modifier,
        };
    });
}

/**
 * The player's partner, when both are in the list and name each other.
 */
export function matchPartner<TPlayer extends Player>(
    players: TPlayer[],
    player: Player,
): TPlayer | undefined {
    const partner = players.find(
        (candidate) => candidate.id === player.match_lock?.partner_id,
    );

    return partner?.match_lock?.partner_id === player.id ? partner : undefined;
}

/**
 * The positions a locked pair can face each other at: those their match lock
 * and both of their own position locks allow. Empty when the locks leave no
 * position they can both play.
 */
export function matchPositions(player: Player, partner: Player): Position[] {
    const locks = [
        player.match_lock?.modifier ?? null,
        player.modifier,
        partner.modifier,
    ];

    return everyPosition.filter((position) =>
        locks.every(
            (lock) =>
                findPositionLock(lock)?.positions.includes(position) ?? true,
        ),
    );
}

/**
 * A badge for each player in a match lock on the board, keyed by player id.
 * Pairs are lettered A, B, C… in order of their first player's id, so a
 * pair keeps its letter while others come and go.
 */
export function matchLockBadges(
    players: Player[],
): Partial<Record<number, MatchLockBadge>> {
    const badges: Partial<Record<number, MatchLockBadge>> = {};
    const pairs = [...players]
        .sort((first, second) => first.id - second.id)
        .flatMap((player) => {
            const partner = matchPartner(players, player);

            return partner !== undefined && player.id < partner.id
                ? [[player, partner] as const]
                : [];
        });

    pairs.forEach(([player, partner], index) => {
        const label =
            index < 26 ? String.fromCharCode(65 + index) : String(index + 1);

        badges[player.id] = { label, partner: partner.codename };
        badges[partner.id] = { label, partner: player.codename };
    });

    return badges;
}
