import { Head, Link } from '@inertiajs/react';
import { teamAccents } from '@/components/team-board';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { gametypes } from '@/domain/board';
import { cn, formatTime } from '@/lib/utils';
import { history } from '@/routes';
import type { HistoryGame, HistorySession, Paginated } from '@/types';

type GameHistoryProps = {
    sessions: Paginated<HistorySession>;
};

/**
 * Every game the user has run, grouped by session, newest session first.
 */
export default function GameHistory({ sessions }: GameHistoryProps) {
    const { links, meta } = sessions;

    return (
        <>
            <Head title="History" />
            <div className="@container flex flex-1 flex-col gap-4 p-4">
                {sessions.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No games yet. Each game you run from the Selector shows
                        up here, grouped by day.
                    </p>
                ) : (
                    sessions.data.map((session) => (
                        <SessionSection key={session.id} session={session} />
                    ))
                )}

                {meta.last_page > 1 && (
                    <nav
                        aria-label="Pages"
                        className="flex items-center justify-between gap-2"
                    >
                        {links.prev === null ? (
                            <span />
                        ) : (
                            <Button variant="outline" asChild>
                                <Link href={links.prev}>Newer sessions</Link>
                            </Button>
                        )}
                        <span className="text-sm text-muted-foreground">
                            Page {meta.current_page} of {meta.last_page}
                        </span>
                        {links.next === null ? (
                            <span />
                        ) : (
                            <Button variant="outline" asChild>
                                <Link href={links.next}>Older sessions</Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

function SessionSection({ session }: { session: HistorySession }) {
    const firstGame = session.games[0];
    const lastGame = session.games[session.games.length - 1];

    return (
        <section className="flex flex-col gap-3 rounded-xl border p-4">
            <header className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="flex items-center gap-2 font-semibold">
                    {formatDay(session.started_at)}
                    {session.is_current && (
                        <Badge variant="secondary">Current session</Badge>
                    )}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {session.games.length}{' '}
                    {session.games.length === 1 ? 'game' : 'games'},{' '}
                    {formatTime(firstGame.played_at)} to{' '}
                    {formatTime(lastGame.played_at)}
                </p>
            </header>
            <ol className="grid gap-3 @3xl:grid-cols-2 @7xl:grid-cols-3">
                {session.games.map((game, index) => (
                    <GameCard key={game.id} game={game} number={index + 1} />
                ))}
            </ol>
        </section>
    );
}

function GameCard({ game, number }: { game: HistoryGame; number: number }) {
    const format = gametypes[game.gametype];
    const teams = format?.teams ?? [
        ...new Set(game.seats.map((seat) => seat.team)),
    ];

    return (
        <li className="flex flex-col rounded-lg border">
            <div className="flex items-baseline justify-between gap-2 px-3 py-2 text-sm">
                <span className="font-medium">Game {number}</span>
                <span className="text-muted-foreground">
                    {formatTime(game.played_at)},{' '}
                    {format?.label ?? game.gametype}
                </span>
            </div>
            <div className="grid grid-cols-2">
                {teams.map((team) => (
                    <ul
                        key={team}
                        aria-label={`${team} team`}
                        className={cn(
                            'flex flex-col gap-1 border-t-4 p-2',
                            teamAccents[team],
                        )}
                    >
                        {game.seats
                            .filter((seat) => seat.team === team)
                            .sort((first, second) => first.slot - second.slot)
                            .map((seat) => (
                                <li
                                    key={seat.player_id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <img
                                        src={`/icons/${seat.position}.svg`}
                                        alt={seat.position}
                                        className="size-6 shrink-0 invert dark:invert-0"
                                    />
                                    <span className="truncate">
                                        {seat.codename}
                                    </span>
                                </li>
                            ))}
                    </ul>
                ))}
            </div>
        </li>
    );
}

/** The day a session started on, e.g. "Tuesday, December 16, 2026". */
function formatDay(timestamp: string): string {
    return new Date(timestamp).toLocaleDateString([], {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });
}

GameHistory.layout = {
    breadcrumbs: [
        {
            title: 'History',
            href: history(),
        },
    ],
};
