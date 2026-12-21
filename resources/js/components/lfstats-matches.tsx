import { Info } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import type { LfstatsSearch } from '@/hooks/use-lfstats-search';
import { sendJson } from '@/lib/request';
import { show } from '@/routes/lfstats/players';
import type { LfstatsMatch, LfstatsPlayerDetails } from '@/types';

type LfstatsMatchesProps = {
    search: LfstatsSearch;
    /** IPL ids of players already on the board. */
    boardIplIds: Set<string>;
    onAdd: (match: LfstatsMatch) => void;
};

/**
 * lfstats players whose callsign matches what is typed. Players who share a
 * callsign are all listed; "Which one?" shows where each plays, so the
 * operator chooses and the app never guesses.
 */
export function LfstatsMatches({
    search,
    boardIplIds,
    onAdd,
}: LfstatsMatchesProps) {
    if (search.status === 'idle') {
        return null;
    }

    if (search.status === 'searching') {
        return (
            <p className="text-xs text-muted-foreground" role="status">
                Searching lfstats…
            </p>
        );
    }

    if (search.status === 'unavailable') {
        return (
            <p className="text-xs text-muted-foreground" role="status">
                lfstats lookup is unavailable right now. Add the player by name
                and type their ratings in the editor.
            </p>
        );
    }

    if (search.matches.length === 0) {
        return (
            <p className="text-xs text-muted-foreground" role="status">
                No lfstats players match. Add them by name instead.
            </p>
        );
    }

    return (
        <section aria-label="lfstats players" className="flex flex-col gap-1">
            <h3 className="text-xs font-medium text-muted-foreground">
                From lfstats
            </h3>
            <ul className="flex flex-col gap-1">
                {search.matches.map((match) => (
                    <LfstatsMatchRow
                        key={match.ipl_id}
                        match={match}
                        isOnBoard={boardIplIds.has(match.ipl_id)}
                        onAdd={onAdd}
                    />
                ))}
            </ul>
        </section>
    );
}

type LfstatsMatchRowProps = {
    match: LfstatsMatch;
    isOnBoard: boolean;
    onAdd: (match: LfstatsMatch) => void;
};

function LfstatsMatchRow({ match, isOnBoard, onAdd }: LfstatsMatchRowProps) {
    const summary = [
        `${match.games_played} ${match.games_played === 1 ? 'game' : 'games'}`,
        match.avg_mvp === null ? null : `${match.avg_mvp.toFixed(1)} MVP`,
    ]
        .filter((part) => part !== null)
        .join(' · ');

    return (
        <li className="rounded-md border px-2 py-1">
            <div className="flex items-center gap-1">
                <button
                    type="button"
                    className="flex min-w-0 flex-1 flex-col items-start rounded-sm text-left hover:bg-accent disabled:cursor-not-allowed disabled:opacity-60"
                    disabled={isOnBoard}
                    onClick={() => onAdd(match)}
                >
                    <span className="truncate text-sm font-medium">
                        {match.codename}
                    </span>
                    <span className="text-xs text-muted-foreground">
                        {isOnBoard ? 'Already on the board' : summary}
                    </span>
                </button>
                {match.same_name_count > 1 && <PlayerDetails match={match} />}
            </div>
        </li>
    );
}

type DetailsState =
    | { status: 'closed' }
    | { status: 'loading' }
    | { status: 'loaded'; details: LfstatsPlayerDetails }
    | { status: 'failed' };

function PlayerDetails({ match }: { match: LfstatsMatch }) {
    const [state, setState] = useState<DetailsState>({ status: 'closed' });

    async function load(): Promise<void> {
        setState({ status: 'loading' });

        try {
            const details = await sendJson<LfstatsPlayerDetails>(
                show(match.ipl_id.replace(/^#/, '')),
            );

            setState(
                details === undefined
                    ? { status: 'failed' }
                    : { status: 'loaded', details },
            );
        } catch {
            setState({ status: 'failed' });
        }
    }

    if (state.status === 'closed') {
        return (
            <Button
                type="button"
                variant="ghost"
                size="sm"
                className="h-auto shrink-0 self-stretch px-1.5 py-1 text-xs"
                aria-label={`Which ${match.codename}? ${match.same_name_count} lfstats players share this callsign`}
                onClick={() => void load()}
            >
                <Info />
                Which one?
            </Button>
        );
    }

    return (
        <p className="shrink-0 text-right text-xs text-muted-foreground">
            {state.status === 'loading' && 'Loading…'}
            {state.status === 'failed' && "Couldn't load details."}
            {state.status === 'loaded' && (
                <>
                    {state.details.home_center ?? 'No home center'}
                    <br />
                    {state.details.last_played === null
                        ? 'Never played'
                        : `Last played ${formatDate(state.details.last_played)}`}
                </>
            )}
        </p>
    );
}

/**
 * lfstats dates are plain days (2026-12-14). Read them as local dates, so
 * the day shown is the day played in any time zone.
 */
function formatDate(day: string): string {
    const [year, month, date] = day.split('-').map(Number);

    return new Date(year, month - 1, date).toLocaleDateString([], {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}
