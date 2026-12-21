import { Link } from '@inertiajs/react';
import { CalendarClock, CirclePlus, CircleStop, History } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatTime } from '@/lib/utils';
import { history } from '@/routes';
import type { LineupHistory } from '@/types';

type SessionMenuProps = {
    session: LineupHistory['session'];
    disabled: boolean;
    onStart: () => void;
    onEnd: () => void;
};

/**
 * Session controls, kept in a menu because they are rarely needed: the day's
 * first run starts a session, and it ends by itself at 4 a.m.
 */
export function SessionMenu({
    session,
    disabled,
    onStart,
    onEnd,
}: SessionMenuProps) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" disabled={disabled}>
                    <CalendarClock />
                    Session
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-56">
                <DropdownMenuLabel className="font-normal">
                    {session === null ? (
                        'No session running. The next run starts one.'
                    ) : (
                        <>
                            Started {formatTime(session.started_at)},{' '}
                            {session.games}{' '}
                            {session.games === 1 ? 'game' : 'games'} so far
                        </>
                    )}
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={onStart}>
                    <CirclePlus />
                    Start new session
                </DropdownMenuItem>
                <DropdownMenuItem disabled={session === null} onSelect={onEnd}>
                    <CircleStop />
                    End session
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href={history()}>
                        <History />
                        Game history
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
