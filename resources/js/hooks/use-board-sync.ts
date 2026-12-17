import { useEffect, useRef, useState } from 'react';
import { toBoardPayload } from '@/domain/board';
import type { Board } from '@/domain/board';
import { sendJson } from '@/lib/request';
import { update } from '@/routes/board';

export type SaveStatus = 'saved' | 'saving' | 'failed';

const SAVE_DELAY_MS = 1000;

/**
 * Save the whole board a moment after it stops changing, and once more if
 * the page is left with changes still unsaved. Every save sends the entire
 * board, so sending the same one twice is harmless.
 */
export function useBoardSync(board: Board): SaveStatus {
    const payload = JSON.stringify(toBoardPayload(board));
    const [savedPayload, setSavedPayload] = useState(payload);
    const [sendingPayload, setSendingPayload] = useState<string | null>(null);
    const [failedPayload, setFailedPayload] = useState<string | null>(null);
    const unsavedPayload = useRef<string | null>(null);

    useEffect(() => {
        unsavedPayload.current = payload === savedPayload ? null : payload;

        if (
            payload === savedPayload ||
            payload === failedPayload ||
            sendingPayload !== null
        ) {
            return;
        }

        const timer = window.setTimeout(() => {
            setSendingPayload(payload);
            void saveBoard(payload)
                .then(() => {
                    setSavedPayload(payload);
                    setFailedPayload(null);
                })
                .catch(() => setFailedPayload(payload))
                .finally(() => setSendingPayload(null));
        }, SAVE_DELAY_MS);

        return () => window.clearTimeout(timer);
    }, [payload, savedPayload, failedPayload, sendingPayload]);

    useEffect(() => {
        function flush(): void {
            if (unsavedPayload.current !== null) {
                void saveBoard(unsavedPayload.current, {
                    keepalive: true,
                }).catch(() => undefined);
            }
        }

        function flushWhenHidden(): void {
            if (document.visibilityState === 'hidden') {
                flush();
            }
        }

        window.addEventListener('pagehide', flush);
        document.addEventListener('visibilitychange', flushWhenHidden);

        return () => {
            window.removeEventListener('pagehide', flush);
            document.removeEventListener('visibilitychange', flushWhenHidden);
            flush();
        };
    }, []);

    if (payload === savedPayload) {
        return 'saved';
    }

    return payload === failedPayload && sendingPayload === null
        ? 'failed'
        : 'saving';
}

/**
 * PUT the board. The payload is kept as a string so boards can be compared
 * cheaply; it is decoded here and re-encoded by `sendJson`.
 */
async function saveBoard(
    payload: string,
    options: { keepalive?: boolean } = {},
): Promise<void> {
    await sendJson(update(), JSON.parse(payload) as unknown, options);
}
