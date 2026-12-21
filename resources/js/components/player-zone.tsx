import { useDroppable } from '@dnd-kit/core';
import { DraggablePlayerCard } from '@/components/player-card';
import type { Placement } from '@/domain/board';
import type { MatchLockBadge } from '@/domain/match-locks';
import { cn } from '@/lib/utils';
import type { Player, SessionGames } from '@/types';

type PlayerZoneProps = {
    title: string;
    zone: string;
    players: Player[];
    emptyText: string;
    sessionGames: SessionGames;
    matchLocks: Partial<Record<number, MatchLockBadge>>;
    onEditPlayer: (player: Player) => void;
};

export function PlayerZone({
    title,
    zone,
    players,
    emptyText,
    sessionGames,
    matchLocks,
    onEditPlayer,
}: PlayerZoneProps) {
    const target: Placement = { zone, slot: null };
    const { setNodeRef, isOver } = useDroppable({ id: zone, data: target });

    return (
        <section
            ref={setNodeRef}
            className={cn(
                'flex min-h-32 flex-col gap-3 rounded-xl border p-4 transition-colors',
                isOver && 'border-primary bg-accent/50',
            )}
        >
            <h2 className="flex items-baseline justify-between font-semibold">
                {title}
                <span className="text-sm font-normal text-muted-foreground">
                    {players.length}
                </span>
            </h2>
            {players.length === 0 ? (
                <p className="text-sm text-muted-foreground">{emptyText}</p>
            ) : (
                <ul className="flex flex-wrap gap-2">
                    {players.map((player) => (
                        <li key={player.id}>
                            <DraggablePlayerCard
                                player={player}
                                sessionGames={sessionGames[player.id]}
                                matchLock={matchLocks[player.id]}
                                onEdit={onEditPlayer}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
