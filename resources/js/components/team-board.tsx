import { useDroppable } from '@dnd-kit/core';
import { DraggablePlayerCard } from '@/components/player-card';
import { playerInSlot } from '@/domain/board';
import type { GametypeFormat, Placement } from '@/domain/board';
import type { MatchLockBadge } from '@/domain/match-locks';
import { cn } from '@/lib/utils';
import type { Player, Position, SessionGames } from '@/types';

export const teamAccents: Record<string, string> = {
    red: 'border-t-red-500',
    blue: 'border-t-blue-500',
};

type TeamBoardProps = {
    team: string;
    format: GametypeFormat;
    players: Player[];
    /** The team's estimated strength, once every slot is filled. */
    total?: number;
    sessionGames: SessionGames;
    matchLocks: Partial<Record<number, MatchLockBadge>>;
    onEditPlayer: (player: Player) => void;
};

export function TeamBoard({
    team,
    format,
    players,
    total,
    sessionGames,
    matchLocks,
    onEditPlayer,
}: TeamBoardProps) {
    return (
        <section
            className={cn(
                'flex flex-col gap-2 rounded-xl border border-t-4 p-4',
                teamAccents[team],
            )}
        >
            <div className="flex items-baseline justify-between gap-2">
                <h2 className="font-semibold capitalize">{team} team</h2>
                {total === undefined ? null : (
                    <span
                        className="text-sm text-muted-foreground tabular-nums"
                        title="The sum of each player's estimated MVP at their position"
                    >
                        {total.toFixed(1)} MVP
                    </span>
                )}
            </div>
            <ol className="flex flex-col gap-2">
                {format.slots.map((position, slot) => {
                    const player = playerInSlot(players, team, slot);

                    return (
                        <TeamSlot
                            key={`${team}-${position}-${slot}`}
                            team={team}
                            slot={slot}
                            position={position}
                            player={player}
                            sessionGames={
                                player === undefined
                                    ? undefined
                                    : sessionGames[player.id]
                            }
                            matchLock={
                                player === undefined
                                    ? undefined
                                    : matchLocks[player.id]
                            }
                            onEditPlayer={onEditPlayer}
                        />
                    );
                })}
            </ol>
        </section>
    );
}

type TeamSlotProps = {
    team: string;
    slot: number;
    position: Position;
    player: Player | undefined;
    sessionGames: number | undefined;
    matchLock: MatchLockBadge | undefined;
    onEditPlayer: (player: Player) => void;
};

function TeamSlot({
    team,
    slot,
    position,
    player,
    sessionGames,
    matchLock,
    onEditPlayer,
}: TeamSlotProps) {
    const target: Placement = { zone: team, slot };
    const { setNodeRef, isOver } = useDroppable({
        id: `${team}-${slot}`,
        data: target,
    });

    return (
        <li
            ref={setNodeRef}
            className={cn(
                'flex min-h-12 items-center gap-3 rounded-lg border border-dashed p-2 transition-colors',
                isOver && 'border-primary bg-accent/50',
            )}
        >
            <img
                src={`/icons/${position}.svg`}
                alt={position}
                className="size-8 shrink-0 invert dark:invert-0"
            />
            <div className="min-w-0 flex-1">
                {player === undefined ? (
                    <span className="text-sm text-muted-foreground capitalize">
                        {position}
                    </span>
                ) : (
                    <DraggablePlayerCard
                        player={player}
                        position={position}
                        sessionGames={sessionGames}
                        matchLock={matchLock}
                        onEdit={onEditPlayer}
                    />
                )}
            </div>
        </li>
    );
}
