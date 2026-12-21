import {
    DndContext,
    DragOverlay,
    KeyboardSensor,
    MouseSensor,
    TouchSensor,
    pointerWithin,
    rectIntersection,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type {
    CollisionDetection,
    DragEndEvent,
    DragStartEvent,
} from '@dnd-kit/core';
import { Head, useRemember } from '@inertiajs/react';
import { Shuffle, Sparkles, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { AddPlayerForm } from '@/components/add-player-form';
import { InfoTip } from '@/components/info-tip';
import { MainCenterSelect } from '@/components/main-center-select';
import { MatchmakerSelect } from '@/components/matchmaker-select';
import { PlayerCard } from '@/components/player-card';
import { PlayerEditor } from '@/components/player-editor';
import { PlayerZone } from '@/components/player-zone';
import { SessionMenu } from '@/components/session-menu';
import { TeamBoard } from '@/components/team-board';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    BENCH,
    PLAYER_POOL,
    gametypes,
    movePlayer,
    returnAllToPool,
    toLineupPayload,
} from '@/domain/board';
import type { Board, Placement } from '@/domain/board';
import { matchLockBadges } from '@/domain/match-locks';
import { matchmake, shuffleTeams, teamBalance } from '@/domain/matchmaker';
import type {
    MatchmakeMode,
    TeamPickOptions,
    TeamPickResult,
} from '@/domain/matchmaker';
import { createRng, randomSeed } from '@/domain/random';
import { useBoardSync } from '@/hooks/use-board-sync';
import type { SaveStatus } from '@/hooks/use-board-sync';
import { useLineupHistory } from '@/hooks/use-lineup-history';
import { useMainCenter } from '@/hooks/use-main-center';
import { useMatchmakeMode } from '@/hooks/use-matchmake-mode';
import { usePlayerActions } from '@/hooks/use-player-actions';
import { cn, formatTime } from '@/lib/utils';
import { selector } from '@/routes';
import type { Center, LineupHistory, Player } from '@/types';

type SelectorProps = {
    players: Player[];
    gametype: string;
    mainCenterId: number | null;
    matchmakeMode: MatchmakeMode;
    centers: Center[];
    history: LineupHistory;
};

/**
 * Drop on whatever is under the pointer. Keyboard drags have no pointer, so
 * they fall back to whichever drop area the dragged card overlaps most.
 */
const collisionDetection: CollisionDetection = (args) => {
    const underPointer = pointerWithin(args);

    return underPointer.length > 0 ? underPointer : rectIntersection(args);
};

const saveStatusText: Record<SaveStatus, string> = {
    saved: 'All changes saved',
    saving: 'Saving…',
    failed: "Couldn't save. Your next change will try again.",
};

export default function Selector({
    players,
    gametype,
    mainCenterId: initialMainCenterId,
    matchmakeMode: initialMatchmakeMode,
    centers,
    history: initialHistory,
}: SelectorProps) {
    const [board, setBoard] = useRemember<Board<Player>>(
        { gametype, players },
        'selector-board',
    );
    const saveStatus = useBoardSync(board);
    const { mainCenterId, changeMainCenter } =
        useMainCenter(initialMainCenterId);
    const { matchmakeMode, changeMatchmakeMode } =
        useMatchmakeMode(initialMatchmakeMode);
    const {
        addPlayer,
        addLfstatsPlayer,
        refreshPlayer,
        updatePlayer,
        setMatchLock,
        deletePlayer,
    } = usePlayerActions(setBoard, mainCenterId);
    const {
        history,
        isSending,
        runLineup,
        undoLastRun,
        startSession,
        endSession,
    } = useLineupHistory(initialHistory);
    const [editingPlayerId, setEditingPlayerId] = useState<number | null>(null);
    const [draggingPlayerId, setDraggingPlayerId] = useState<number | null>(
        null,
    );
    const sensors = useSensors(
        useSensor(MouseSensor, { activationConstraint: { distance: 5 } }),
        useSensor(TouchSensor, {
            activationConstraint: { delay: 100, tolerance: 8 },
        }),
        useSensor(KeyboardSensor),
    );

    const format = gametypes[board.gametype];
    const poolPlayers = board.players.filter(
        (player) => player.zone === PLAYER_POOL,
    );
    const benchPlayers = board.players.filter(
        (player) => player.zone === BENCH,
    );
    const hasTeamPlayers = board.players.some((player) =>
        format.teams.includes(player.zone),
    );
    const boardIplIds = new Set(
        board.players.flatMap((player) =>
            player.ipl_id === null ? [] : [player.ipl_id],
        ),
    );
    const balance = teamBalance(board.players, board.gametype);
    const matchLocks = matchLockBadges(board.players);
    const canRunLineup = toLineupPayload(board) !== null;
    const draggingPlayer = board.players.find(
        (player) => player.id === draggingPlayerId,
    );
    const editingPlayer = board.players.find(
        (player) => player.id === editingPlayerId,
    );

    function editPlayer(player: Player): void {
        setEditingPlayerId(player.id);
    }

    function handleDragStart(event: DragStartEvent): void {
        setDraggingPlayerId(Number(event.active.id));
    }

    function handleDragEnd(event: DragEndEvent): void {
        setDraggingPlayerId(null);

        const target = event.over?.data.current as Placement | undefined;

        if (target === undefined) {
            return;
        }

        const playerId = Number(event.active.id);

        setBoard((current) => ({
            ...current,
            players: movePlayer(current.players, playerId, target),
        }));
    }

    function changeGametype(nextGametype: string): void {
        setBoard((current) => ({
            gametype: nextGametype,
            players: returnAllToPool(current.players),
        }));
    }

    /**
     * Matchmake or shuffle with a fresh seed, so every press deals again. On
     * failure the board stays as it was and the reason is shown.
     */
    function pickTeams(
        pick: (
            players: Player[],
            options: TeamPickOptions,
        ) => TeamPickResult<Player>,
    ): void {
        const result = pick(board.players, {
            gametype: board.gametype,
            lastPlayed: history.last_played,
            rng: createRng(randomSeed()),
        });

        if (!result.ok) {
            toast.error(result.error);

            return;
        }

        setBoard((current) => ({ ...current, players: result.players }));
    }

    function returnTeamsToPool(): void {
        setBoard((current) => ({
            ...current,
            players: returnAllToPool(current.players),
        }));
    }

    return (
        <>
            <Head title="Selector" />
            <DndContext
                sensors={sensors}
                collisionDetection={collisionDetection}
                onDragStart={handleDragStart}
                onDragEnd={handleDragEnd}
                onDragCancel={() => setDraggingPlayerId(null)}
            >
                {/* Columns follow the room the board has, not the screen, so the open sidebar counts. */}
                <div className="@container flex flex-1 flex-col">
                    <div className="grid items-start gap-4 p-4 @6xl:grid-cols-[16rem_minmax(0,1fr)_minmax(0,2fr)]">
                        <section className="flex flex-col gap-4 rounded-xl border p-4">
                            <MainCenterSelect
                                centers={centers}
                                value={mainCenterId}
                                onChange={(centerId) =>
                                    void changeMainCenter(centerId)
                                }
                            />
                            <AddPlayerForm
                                boardIplIds={boardIplIds}
                                onAdd={addPlayer}
                                onAddFromLfstats={addLfstatsPlayer}
                            />
                            <div className="flex flex-col gap-2">
                                <div className="flex items-center">
                                    <Label htmlFor="gametype">Game type</Label>
                                    <InfoTip topic="Game type">
                                        Changing the game type sends every team
                                        player back to the pool.
                                    </InfoTip>
                                </div>
                                <Select
                                    value={board.gametype}
                                    onValueChange={changeGametype}
                                >
                                    <SelectTrigger
                                        id="gametype"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {Object.entries(gametypes).map(
                                            ([key, option]) => (
                                                <SelectItem
                                                    key={key}
                                                    value={key}
                                                >
                                                    {option.label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                            </div>
                            <MatchmakerSelect
                                value={matchmakeMode}
                                onChange={(mode) =>
                                    void changeMatchmakeMode(mode)
                                }
                            />
                            <p
                                role="status"
                                className={cn(
                                    'text-sm text-muted-foreground',
                                    saveStatus === 'failed' &&
                                        'text-destructive',
                                )}
                            >
                                {saveStatusText[saveStatus]}
                            </p>
                        </section>

                        {/* Stacked in one column, the bench goes above the pool, so the pool sits right above the teams and drags between them stay short. */}
                        <div className="flex flex-col-reverse gap-4 @6xl:flex-col">
                            <PlayerZone
                                title="Player Pool"
                                zone={PLAYER_POOL}
                                players={poolPlayers}
                                emptyText="No players in the pool."
                                sessionGames={history.session_games}
                                matchLocks={matchLocks}
                                onEditPlayer={editPlayer}
                            />
                            <PlayerZone
                                title="Bench"
                                zone={BENCH}
                                players={benchPlayers}
                                emptyText="Benched players sit out matchmaking."
                                sessionGames={history.session_games}
                                matchLocks={matchLocks}
                                onEditPlayer={editPlayer}
                            />
                        </div>

                        <section className="flex flex-col gap-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">Teams</h2>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        onClick={() =>
                                            pickTeams((players, options) =>
                                                matchmake(players, {
                                                    ...options,
                                                    mode: matchmakeMode,
                                                }),
                                            )
                                        }
                                    >
                                        <Sparkles />
                                        Matchmake
                                    </Button>
                                    <Button
                                        variant="outline"
                                        onClick={() => pickTeams(shuffleTeams)}
                                    >
                                        <Shuffle />
                                        Shuffle
                                    </Button>
                                    <Button
                                        variant="outline"
                                        disabled={!hasTeamPlayers}
                                        onClick={returnTeamsToPool}
                                    >
                                        Return all to Pool
                                    </Button>
                                </div>
                            </div>
                            <div className="grid gap-4 @2xl:grid-cols-2">
                                {format.teams.map((team) => (
                                    <TeamBoard
                                        key={team}
                                        team={team}
                                        format={format}
                                        players={board.players}
                                        sessionGames={history.session_games}
                                        matchLocks={matchLocks}
                                        total={
                                            balance?.totals.find(
                                                (entry) => entry.team === team,
                                            )?.total
                                        }
                                        onEditPlayer={editPlayer}
                                    />
                                ))}
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-sm text-muted-foreground">
                                    {balance === null ? (
                                        'Fill every slot to see how even the teams are.'
                                    ) : (
                                        <>
                                            Teams within{' '}
                                            {balance.gap.toFixed(1)} MVP. Widest
                                            matchup:{' '}
                                            <span className="capitalize">
                                                {balance.widestMatchup.position}
                                            </span>
                                            ,{' '}
                                            {balance.widestMatchup.gap.toFixed(
                                                1,
                                            )}{' '}
                                            apart.
                                        </>
                                    )}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <SessionMenu
                                        session={history.session}
                                        disabled={isSending}
                                        onStart={() => void startSession()}
                                        onEnd={() => void endSession()}
                                    />
                                    {history.latest_lineup === null ? null : (
                                        <Button
                                            variant="outline"
                                            disabled={isSending}
                                            onClick={() => void undoLastRun()}
                                        >
                                            <Undo2 />
                                            Undo last run (
                                            {formatTime(
                                                history.latest_lineup
                                                    .created_at,
                                            )}
                                            )
                                        </Button>
                                    )}
                                    <Button
                                        disabled={!canRunLineup || isSending}
                                        title={
                                            canRunLineup
                                                ? 'Save this lineup to the session’s history'
                                                : 'Fill every slot with a saved player first'
                                        }
                                        onClick={() => void runLineup(board)}
                                    >
                                        Run this team
                                    </Button>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>
                <DragOverlay dropAnimation={null}>
                    {draggingPlayer === undefined ? null : (
                        <PlayerCard
                            player={draggingPlayer}
                            sessionGames={
                                history.session_games[draggingPlayer.id]
                            }
                            matchLock={matchLocks[draggingPlayer.id]}
                        />
                    )}
                </DragOverlay>
            </DndContext>
            <PlayerEditor
                player={editingPlayer}
                players={board.players}
                positionsPlayed={
                    editingPlayer === undefined
                        ? undefined
                        : history.positions_played[editingPlayer.id]
                }
                centers={centers}
                onChange={(player, changes) =>
                    void updatePlayer(player, changes)
                }
                onMatchLockChange={(player, partner, modifier) =>
                    void setMatchLock(board.players, player, partner, modifier)
                }
                onRefresh={refreshPlayer}
                onDelete={(player) => {
                    setEditingPlayerId(null);
                    void deletePlayer(board.players, player);
                }}
                onClose={() => setEditingPlayerId(null)}
            />
        </>
    );
}

Selector.layout = {
    breadcrumbs: [
        {
            title: 'Selector',
            href: selector(),
        },
    ],
};
