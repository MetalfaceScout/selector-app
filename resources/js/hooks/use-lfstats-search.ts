import { useEffect, useState } from 'react';
import { sendJson } from '@/lib/request';
import { index } from '@/routes/lfstats/players';
import type { LfstatsMatch } from '@/types';

export type LfstatsSearch =
    | { status: 'idle' }
    | { status: 'searching' }
    | { status: 'found'; matches: LfstatsMatch[] }
    | { status: 'unavailable' };

/** Wait this long after the last keystroke before searching. */
const TYPING_PAUSE_MS = 250;

/**
 * Search lfstats by callsign as the operator types. One request goes out
 * once typing pauses; a newer search cancels an older one, so a slow answer
 * can never replace a newer one.
 */
export function useLfstatsSearch(search: string): LfstatsSearch {
    const term = search.trim();
    const [answer, setAnswer] = useState<{
        term: string;
        result: LfstatsSearch;
    }>({ term: '', result: { status: 'idle' } });

    useEffect(() => {
        if (term === '') {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            sendJson<LfstatsMatch[]>(
                index({ query: { search: term } }),
                undefined,
                { signal: controller.signal },
            )
                .then((matches) =>
                    setAnswer({
                        term,
                        result: { status: 'found', matches: matches ?? [] },
                    }),
                )
                .catch(() => {
                    if (!controller.signal.aborted) {
                        setAnswer({ term, result: { status: 'unavailable' } });
                    }
                });
        }, TYPING_PAUSE_MS);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [term]);

    if (term === '') {
        return { status: 'idle' };
    }

    return answer.term === term ? answer.result : { status: 'searching' };
}
