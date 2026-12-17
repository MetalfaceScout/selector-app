import formatTable from '../../sm5-formats.json';
import type { Position } from '@/types';

export const PLAYER_POOL = 'player-pool';
export const BENCH = 'bench';

export type GametypeFormat = {
    label: string;
    teams: string[];
    slots: Position[];
};

/**
 * The gametype format table. The server validates saved boards against the same file.
 */
export const gametypes = formatTable as Record<string, GametypeFormat>;

export type Placement = {
    zone: string;
    slot: number | null;
};

export type PlacedPlayer = Placement & {
    id: number;
};

export type Board<TPlayer extends PlacedPlayer = PlacedPlayer> = {
    gametype: string;
    players: TPlayer[];
};

/**
 * Move a player to a zone or a team slot. If another player already holds
 * that slot, the two swap places.
 */
export function movePlayer<TPlayer extends PlacedPlayer>(
    players: TPlayer[],
    playerId: number,
    target: Placement,
): TPlayer[] {
    const moving = players.find((player) => player.id === playerId);

    if (
        moving === undefined ||
        (moving.zone === target.zone && moving.slot === target.slot)
    ) {
        return players;
    }

    const occupant =
        target.slot === null
            ? undefined
            : playerInSlot(players, target.zone, target.slot);

    return players.map((player) => {
        if (player.id === moving.id) {
            return { ...player, zone: target.zone, slot: target.slot };
        }

        if (player.id === occupant?.id) {
            return { ...player, zone: moving.zone, slot: moving.slot };
        }

        return player;
    });
}

/**
 * Send every team player back to the pool. Benched players stay benched.
 */
export function returnAllToPool<TPlayer extends PlacedPlayer>(
    players: TPlayer[],
): TPlayer[] {
    return players.map((player) =>
        player.zone === PLAYER_POOL || player.zone === BENCH
            ? player
            : { ...player, zone: PLAYER_POOL, slot: null },
    );
}

export function playerInSlot<TPlayer extends PlacedPlayer>(
    players: TPlayer[],
    team: string,
    slot: number,
): TPlayer | undefined {
    return players.find(
        (player) => player.zone === team && player.slot === slot,
    );
}

/**
 * A player added on this page whose save has not come back yet. Until it
 * does, the player has a temporary negative id the server does not know.
 */
export function isPending(player: PlacedPlayer): boolean {
    return player.id < 0;
}

/**
 * Put a player back after a failed delete: in their old spot if it is still
 * free and still exists in this gametype, otherwise in the pool.
 */
export function restorePlayer<TPlayer extends PlacedPlayer>(
    board: Board<TPlayer>,
    player: TPlayer,
): Board<TPlayer> {
    const slotCount = gametypes[board.gametype]?.slots.length ?? 0;
    const canReturnToSpot =
        player.slot === null ||
        (player.slot < slotCount &&
            playerInSlot(board.players, player.zone, player.slot) ===
                undefined);

    return {
        ...board,
        players: [
            ...board.players,
            canReturnToSpot
                ? player
                : { ...player, zone: PLAYER_POOL, slot: null },
        ],
    };
}

/**
 * The body of the whole-board save: the gametype and each saved player's
 * place, nothing else.
 */
export function toBoardPayload(board: Board): Board {
    return {
        gametype: board.gametype,
        players: board.players
            .filter((player) => !isPending(player))
            .map(({ id, zone, slot }) => ({ id, zone, slot })),
    };
}

export type LineupSeat = {
    id: number;
    team: string;
    slot: number;
};

/**
 * The body of "Run this team": who sits in each team slot. Null until every
 * slot holds a saved player, because only a full lineup can be run.
 */
export function toLineupPayload(
    board: Board,
): { gametype: string; players: LineupSeat[] } | null {
    const format = gametypes[board.gametype];
    const seats = format.teams.flatMap((team) =>
        format.slots.map((_, slot) => playerInSlot(board.players, team, slot)),
    );

    if (seats.some((player) => player === undefined || isPending(player))) {
        return null;
    }

    return {
        gametype: board.gametype,
        players: (seats as PlacedPlayer[]).map(({ id, zone, slot }) => ({
            id,
            team: zone,
            slot: slot as number,
        })),
    };
}
