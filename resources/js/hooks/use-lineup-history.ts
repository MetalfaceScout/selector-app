import { useRemember } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { toLineupPayload } from '@/domain/board';
import type { Board } from '@/domain/board';
import { sendJson } from '@/lib/request';
import { destroy, store } from '@/routes/lineups';
import { end, store as startPlaySession } from '@/routes/play-sessions';
import type { LineupHistory } from '@/types';

/**
 * The browser's time zone. A session ends at the next 4 a.m. there.
 */
function browserTimeZone(): string {
    return Intl.DateTimeFormat().resolvedOptions().timeZone;
}

/**
 * The current session's runs. "Run this team" records the lineup on the
 * board, starting a session if none is running; "Undo last run" forgets the
 * latest one. Starting or ending a session by hand resets the game counts and
 * sit-outs. The server answers each with the new history, which decides who
 * sits out next. None of them moves anyone on the board.
 */
export function useLineupHistory(initialHistory: LineupHistory) {
    const [history, setHistory] = useRemember(
        initialHistory,
        'selector-history',
    );
    const [isSending, setIsSending] = useState(false);

    async function send(
        request: () => Promise<LineupHistory | undefined>,
        { success, failure }: { success: string; failure: string },
    ): Promise<void> {
        setIsSending(true);

        try {
            const nextHistory = await request();

            if (nextHistory !== undefined) {
                setHistory(nextHistory);
            }

            toast.success(success);
        } catch {
            toast.error(failure);
        } finally {
            setIsSending(false);
        }
    }

    async function runLineup(board: Board): Promise<void> {
        const lineup = toLineupPayload(board);

        if (lineup === null || isSending) {
            return;
        }

        await send(
            () =>
                sendJson<LineupHistory>(store(), {
                    ...lineup,
                    timezone: browserTimeZone(),
                }),
            {
                success: 'Lineup saved. Whoever sat out goes first next time.',
                failure:
                    "Couldn't save this lineup. Reload the page and try again.",
            },
        );
    }

    async function undoLastRun(): Promise<void> {
        const latestLineup = history.latest_lineup;

        if (latestLineup === null || isSending) {
            return;
        }

        await send(() => sendJson<LineupHistory>(destroy(latestLineup.id)), {
            success: 'Last run undone.',
            failure:
                "Couldn't undo the last run. Reload the page and try again.",
        });
    }

    async function startSession(): Promise<void> {
        if (isSending) {
            return;
        }

        await send(
            () =>
                sendJson<LineupHistory>(startPlaySession(), {
                    timezone: browserTimeZone(),
                }),
            {
                success: 'New session started. Game counts start over.',
                failure:
                    "Couldn't start a new session. Reload the page and try again.",
            },
        );
    }

    async function endSession(): Promise<void> {
        const session = history.session;

        if (session === null || isSending) {
            return;
        }

        await send(() => sendJson<LineupHistory>(end(session.id)), {
            success: 'Session ended. The next run starts a new one.',
            failure: "Couldn't end the session. Reload the page and try again.",
        });
    }

    return {
        history,
        isSending,
        runLineup,
        undoLastRun,
        startSession,
        endSession,
    };
}
