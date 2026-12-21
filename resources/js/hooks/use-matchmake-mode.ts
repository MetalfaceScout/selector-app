import { useRemember } from '@inertiajs/react';
import { toast } from 'sonner';
import type { MatchmakeMode } from '@/domain/matchmaker';
import { sendJson } from '@/lib/request';
import { update } from '@/routes/matchmake-mode';

/**
 * Which matchmaker the Matchmake button uses. Changing it shows at once and
 * is saved straight away; if the save fails, the old choice comes back.
 */
export function useMatchmakeMode(initialMode: MatchmakeMode) {
    const [matchmakeMode, setMatchmakeMode] = useRemember(
        initialMode,
        'selector-matchmake-mode',
    );

    async function changeMatchmakeMode(mode: MatchmakeMode): Promise<void> {
        const previousMode = matchmakeMode;
        setMatchmakeMode(mode);

        try {
            await sendJson(update(), { matchmake_mode: mode });
        } catch {
            setMatchmakeMode(previousMode);
            toast.error("Couldn't change the matchmaker.");
        }
    }

    return { matchmakeMode, changeMatchmakeMode };
}
