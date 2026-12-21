import { useDraggable } from '@dnd-kit/core';
import { Crosshair, Ellipsis, Link2, Star } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { isPending } from '@/domain/board';
import type { MatchLockBadge } from '@/domain/match-locks';
import { findPositionLock } from '@/domain/position-locks';
import { cn } from '@/lib/utils';
import type { Player, Position } from '@/types';

type PlayerCardProps = {
    player: Player;
    /** The position of the team slot the player sits in, to show their rating for it. */
    position?: Position;
    /** Games the player has played this session; undefined when none. */
    sessionGames?: number;
    /** Their match lock's letter and partner; undefined when they have none. */
    matchLock?: MatchLockBadge;
};

function PlayerCardContent({
    player,
    position,
    sessionGames,
    matchLock,
}: PlayerCardProps) {
    const matchModifier =
        matchLock === undefined ? null : (player.match_lock?.modifier ?? null);
    const lock = findPositionLock(matchModifier ?? player.modifier);
    const rating =
        position === undefined
            ? undefined
            : player.positions.find((entry) => entry.position === position);

    return (
        <div className="relative flex items-center justify-between gap-3 px-3 py-1.5 text-sm">
            {player.vip && (
                <span
                    title="VIP: plays every game"
                    className="absolute -top-2 -left-2 rounded-full border bg-card p-0.5"
                >
                    <Star
                        aria-hidden
                        className="size-3 fill-amber-400 text-amber-500"
                    />
                </span>
            )}
            {matchLock !== undefined && (
                <span
                    title={`Match lock ${matchLock.label}: faces ${matchLock.partner}`}
                    className="absolute -top-2 right-1 flex items-center gap-0.5 rounded-full border bg-card px-1 text-[0.625rem] leading-4 font-semibold text-teal-700 dark:text-teal-300"
                >
                    <Link2 aria-hidden className="size-3" />
                    {matchLock.label}
                </span>
            )}
            <span
                className={cn(
                    'truncate font-medium',
                    lock?.className,
                    isPending(player) && 'opacity-60',
                )}
            >
                {player.codename}
                {player.vip && <span className="sr-only">, VIP</span>}
                {matchLock !== undefined && (
                    <span className="sr-only">, faces {matchLock.partner}</span>
                )}
                {lock !== undefined && (
                    <span className="sr-only">, locked to {lock.label}</span>
                )}
            </span>
            <span className="flex shrink-0 items-center gap-2">
                {sessionGames === undefined ? null : (
                    <span
                        className="flex items-center gap-0.5 rounded-full bg-muted px-1.5 text-xs font-medium tabular-nums"
                        title={`${sessionGames} ${sessionGames === 1 ? 'game' : 'games'} this session`}
                    >
                        <Crosshair aria-hidden className="size-3" />
                        {sessionGames}
                        <span className="sr-only">
                            {sessionGames === 1 ? ' game' : ' games'} this
                            session
                        </span>
                    </span>
                )}
                {position !== undefined && (
                    <span
                        className="text-xs text-muted-foreground tabular-nums"
                        title={`${position} MVP`}
                    >
                        {rating === undefined ? '—' : rating.avg_mvp.toFixed(1)}
                    </span>
                )}
            </span>
        </div>
    );
}

/** The card shown under the pointer while dragging. */
export function PlayerCard(props: PlayerCardProps) {
    return (
        <div className="rounded-md border bg-card shadow-xs">
            <PlayerCardContent {...props} />
        </div>
    );
}

type DraggablePlayerCardProps = PlayerCardProps & {
    onEdit: (player: Player) => void;
};

/**
 * The drag listeners sit on the name, not the whole card, so pressing Enter
 * on the edit button opens the editor instead of starting a keyboard drag.
 */
export function DraggablePlayerCard({
    player,
    position,
    sessionGames,
    matchLock,
    onEdit,
}: DraggablePlayerCardProps) {
    const { attributes, listeners, setNodeRef, isDragging } = useDraggable({
        id: player.id,
    });

    return (
        <div
            ref={setNodeRef}
            className={cn(
                'flex items-center rounded-md border bg-card shadow-xs',
                isDragging && 'opacity-40',
            )}
        >
            <div
                {...listeners}
                {...attributes}
                className="min-w-0 flex-1 cursor-grab touch-manipulation rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring active:cursor-grabbing"
            >
                <PlayerCardContent
                    player={player}
                    position={position}
                    sessionGames={sessionGames}
                    matchLock={matchLock}
                />
            </div>
            {!isPending(player) && (
                <Button
                    variant="ghost"
                    size="icon"
                    className="mr-0.5 shrink-0"
                    aria-label={`Edit ${player.codename}`}
                    onClick={() => onEdit(player)}
                >
                    <Ellipsis />
                </Button>
            )}
        </div>
    );
}
