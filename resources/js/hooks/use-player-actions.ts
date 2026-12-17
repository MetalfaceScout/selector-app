import { useRef } from 'react';
import type { Dispatch, SetStateAction } from 'react';
import { toast } from 'sonner';
import { PLAYER_POOL, restorePlayer } from '@/domain/board';
import type { Board } from '@/domain/board';
import { lockMatch, revertMatchLocks, unlockMatch } from '@/domain/match-locks';
import { applyPlayerChanges, revertPlayerChanges } from '@/domain/players';
import type { PlayerChanges } from '@/domain/players';
import { RequestError, sendJson } from '@/lib/request';
import { store as storeFromLfstats } from '@/routes/lfstats/players';
import { destroy, refresh, store, update } from '@/routes/players';
import {
    destroy as destroyMatchLock,
    update as updateMatchLock,
} from '@/routes/players/match-lock';
import type { LfstatsMatch, Player, PositionLock } from '@/types';

type SetBoard = Dispatch<SetStateAction<Board<Player>>>;

/**
 * What to tell the operator when a request that reaches lfstats fails.
 */
function lfstatsFailureMessage(error: unknown, fallback: string): string {
    if (!(error instanceof RequestError)) {
        return fallback;
    }

    if (error.status === 503) {
        return "lfstats can't be reached right now. Add the player by name and type their ratings instead.";
    }

    if (error.status === 429) {
        return 'Too many lfstats lookups. Wait a minute and try again.';
    }

    return error.firstError('ipl_id') ?? fallback;
}

/**
 * Add, edit and delete players optimistically: the board changes at once, the
 * request follows, and a failed request undoes only its own change.
 *
 * New players get the main center; the server sets the same one.
 */
export function usePlayerActions(
    setBoard: SetBoard,
    mainCenterId: number | null,
) {
    const nextTemporaryId = useRef(-1);

    function mapPlayer(
        playerId: number,
        transform: (player: Player) => Player,
    ): void {
        setBoard((board) => ({
            ...board,
            players: board.players.map((player) =>
                player.id === playerId ? transform(player) : player,
            ),
        }));
    }

    /**
     * Show the new player at once with a temporary id, then swap in the saved
     * player, keeping wherever they were dragged meanwhile. On failure the
     * placeholder is removed and the message to show is returned.
     */
    async function addPending(
        placeholder: Pick<
            Player,
            'codename' | 'ipl_id' | 'avg_mvp' | 'games_played'
        >,
        save: () => Promise<Player | undefined>,
        failureMessage: (error: unknown) => string,
    ): Promise<string | undefined> {
        const temporaryId = nextTemporaryId.current;
        nextTemporaryId.current -= 1;

        setBoard((board) => ({
            ...board,
            players: [
                ...board.players,
                {
                    ...placeholder,
                    id: temporaryId,
                    zone: PLAYER_POOL,
                    slot: null,
                    modifier: null,
                    vip: false,
                    match_lock: null,
                    center_id: mainCenterId,
                    positions: [],
                },
            ],
        }));

        try {
            const saved = await save();

            if (saved === undefined) {
                throw new Error('The server did not return the new player.');
            }

            mapPlayer(temporaryId, (pending) => ({
                ...saved,
                zone: pending.zone,
                slot: pending.slot,
            }));

            return undefined;
        } catch (error) {
            setBoard((board) => ({
                ...board,
                players: board.players.filter(
                    (player) => player.id !== temporaryId,
                ),
            }));

            return failureMessage(error);
        }
    }

    /**
     * A new player rated by hand.
     */
    function addPlayer(codename: string): Promise<string | undefined> {
        return addPending(
            { codename, ipl_id: null, avg_mvp: null, games_played: 0 },
            () => sendJson<Player>(store(), { codename }),
            (error) =>
                (error instanceof RequestError
                    ? error.firstError('codename')
                    : undefined) ?? `Couldn't add ${codename}.`,
        );
    }

    /**
     * An lfstats player. The server looks up their current ratings, so the
     * card fills in when it answers.
     */
    function addLfstatsPlayer(
        match: LfstatsMatch,
    ): Promise<string | undefined> {
        return addPending(
            {
                codename: match.codename,
                ipl_id: match.ipl_id,
                avg_mvp: match.avg_mvp,
                games_played: match.games_played,
            },
            () =>
                sendJson<Player>(storeFromLfstats(), { ipl_id: match.ipl_id }),
            (error) =>
                lfstatsFailureMessage(error, `Couldn't add ${match.codename}.`),
        );
    }

    /**
     * Bring an lfstats player's name and ratings up to date. Not optimistic:
     * the new figures are only known once lfstats answers.
     */
    async function refreshPlayer(player: Player): Promise<void> {
        try {
            const refreshed = await sendJson<Player>(refresh(player.id));

            if (refreshed === undefined) {
                throw new Error('The server did not return the player.');
            }

            mapPlayer(player.id, (current) => ({
                ...refreshed,
                zone: current.zone,
                slot: current.slot,
            }));
            toast.success(`Updated ${refreshed.codename} from lfstats.`);
        } catch (error) {
            toast.error(
                error instanceof RequestError && error.status === 422
                    ? `lfstats no longer has ${player.codename}.`
                    : lfstatsFailureMessage(
                          error,
                          `Couldn't refresh ${player.codename}.`,
                      ),
            );
        }
    }

    async function updatePlayer(
        player: Player,
        changes: PlayerChanges,
    ): Promise<void> {
        mapPlayer(player.id, (current) => applyPlayerChanges(current, changes));

        try {
            await sendJson(update(player.id), changes);
        } catch {
            mapPlayer(player.id, (current) =>
                revertPlayerChanges(current, player, changes),
            );
            toast.error(`Couldn't save changes to ${player.codename}.`);
        }
    }

    /**
     * Lock a player to face a partner in every game, or end their lock when
     * the partner is null. `players` is the board as the editor saw it: both
     * players, and anyone a new lock leaves behind, change at once, and a
     * failed request puts back only the locks it changed.
     */
    async function setMatchLock(
        players: Player[],
        player: Player,
        partner: Player | null,
        modifier: PositionLock | null,
    ): Promise<void> {
        const change = (current: Player[]): Player[] =>
            partner === null
                ? unlockMatch(current, player.id)
                : lockMatch(current, player.id, partner.id, modifier);
        const after = change(players);

        setBoard((board) => ({ ...board, players: change(board.players) }));

        try {
            if (partner === null) {
                await sendJson(destroyMatchLock(player.id));
            } else {
                await sendJson(updateMatchLock(player.id), {
                    partner_id: partner.id,
                    modifier,
                });
            }
        } catch (error) {
            setBoard((board) => ({
                ...board,
                players: revertMatchLocks(board.players, players, after),
            }));
            toast.error(
                (error instanceof RequestError
                    ? error.firstError('partner_id')
                    : undefined) ??
                    `Couldn't save ${player.codename}'s match lock.`,
            );
        }
    }

    /**
     * Delete a player. Their match lock ends with them, as on the server, and
     * comes back if the delete fails.
     */
    async function deletePlayer(player: Player): Promise<void> {
        setBoard((board) => ({
            ...board,
            players: unlockMatch(board.players, player.id).filter(
                (current) => current.id !== player.id,
            ),
        }));

        try {
            await sendJson(destroy(player.id));
        } catch {
            setBoard((board) => {
                const restored = restorePlayer(board, player);

                return player.match_lock === null
                    ? restored
                    : {
                          ...restored,
                          players: lockMatch(
                              restored.players,
                              player.id,
                              player.match_lock.partner_id,
                              player.match_lock.modifier,
                          ),
                      };
            });
            toast.error(`Couldn't delete ${player.codename}.`);
        }
    }

    return {
        addPlayer,
        addLfstatsPlayer,
        refreshPlayer,
        updatePlayer,
        setMatchLock,
        deletePlayer,
    };
}
