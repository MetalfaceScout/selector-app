import type { Player, Position, PositionLock } from '@/types';

/**
 * The record fields the editor can change. Absent keys are left alone; null
 * clears a lock or center, and a null rating makes that position unrated.
 */
export type PlayerChanges = {
    modifier?: PositionLock | null;
    vip?: boolean;
    center_id?: number | null;
    ratings?: Partial<Record<Position, number | null>>;
};

/**
 * Apply changes the way the server will: a rating entered by hand is an
 * estimate, so it has no games and no accuracy.
 */
export function applyPlayerChanges(
    player: Player,
    changes: PlayerChanges,
): Player {
    let positions = player.positions;

    for (const [position, avgMvp] of ratingEntries(changes)) {
        positions = positions.filter((rating) => rating.position !== position);

        if (avgMvp !== null) {
            positions = [
                ...positions,
                {
                    position,
                    avg_mvp: avgMvp,
                    avg_accuracy: null,
                    games: 0,
                    center_id: null,
                },
            ];
        }
    }

    return {
        ...player,
        modifier:
            changes.modifier === undefined ? player.modifier : changes.modifier,
        vip: changes.vip === undefined ? player.vip : changes.vip,
        center_id:
            changes.center_id === undefined
                ? player.center_id
                : changes.center_id,
        positions,
    };
}

/**
 * Undo one failed change, restoring only the fields and ratings it touched so
 * that other edits made in the meantime survive.
 */
export function revertPlayerChanges(
    player: Player,
    before: Player,
    changes: PlayerChanges,
): Player {
    let positions = player.positions;

    for (const [position] of ratingEntries(changes)) {
        const previous = before.positions.find(
            (rating) => rating.position === position,
        );

        positions = positions.filter((rating) => rating.position !== position);

        if (previous !== undefined) {
            positions = [...positions, previous];
        }
    }

    return {
        ...player,
        modifier:
            changes.modifier === undefined ? player.modifier : before.modifier,
        vip: changes.vip === undefined ? player.vip : before.vip,
        center_id:
            changes.center_id === undefined
                ? player.center_id
                : before.center_id,
        positions,
    };
}

function ratingEntries(changes: PlayerChanges): [Position, number | null][] {
    const entries = Object.entries(changes.ratings ?? {}) as [
        Position,
        number | null | undefined,
    ][];

    return entries.filter(
        (entry): entry is [Position, number | null] => entry[1] !== undefined,
    );
}
