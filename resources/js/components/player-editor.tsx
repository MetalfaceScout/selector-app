import { ExternalLink, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import type { FocusEvent, KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { isPending } from '@/domain/board';
import { matchPartner, matchPositions } from '@/domain/match-locks';
import type { PlayerChanges } from '@/domain/players';
import { positionLocks } from '@/domain/position-locks';
import type {
    Center,
    Player,
    PlayerRating,
    Position,
    PositionCounts,
    PositionLock,
} from '@/types';

/** Matches App\Position::label(). */
const positionLabels: Record<Position, string> = {
    commander: 'Commander',
    heavy: 'Heavy Weapons',
    scout: 'Scout',
    ammo: 'Ammo Carrier',
    medic: 'Medic',
};

const positions = Object.keys(positionLabels) as Position[];

/** Select items cannot have an empty value, so these stand in for null. */
const NO_LOCK = 'none';
const ALL_CENTERS = 'all';
const NO_PARTNER = 'none';
const ANY_POSITION = 'any';

type MatchLockChange = (
    player: Player,
    partner: Player | null,
    modifier: PositionLock | null,
) => void;

type PlayerEditorProps = {
    player: Player | undefined;
    /** Everyone on the board, to pick a match lock partner from. */
    players: Player[];
    /** How many saved games the player has played at each position, in every session. */
    positionsPlayed: PositionCounts | undefined;
    centers: Center[];
    onChange: (player: Player, changes: PlayerChanges) => void;
    onMatchLockChange: MatchLockChange;
    onRefresh: (player: Player) => Promise<void>;
    onDelete: (player: Player) => void;
    onClose: () => void;
};

export function PlayerEditor({
    player,
    players,
    positionsPlayed,
    centers,
    onChange,
    onMatchLockChange,
    onRefresh,
    onDelete,
    onClose,
}: PlayerEditorProps) {
    const [isRefreshing, setIsRefreshing] = useState(false);

    async function refreshPlayer(current: Player): Promise<void> {
        setIsRefreshing(true);

        try {
            await onRefresh(current);
        } finally {
            setIsRefreshing(false);
        }
    }

    return (
        <Dialog
            open={player !== undefined}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            {/* Taller than a short screen now, so it scrolls instead of running off the top and bottom. */}
            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                {player !== undefined && (
                    <>
                        <DialogHeader>
                            <DialogTitle>{player.codename}</DialogTitle>
                            <DialogDescription>
                                {player.ipl_id === null ? null : (
                                    <>
                                        <a
                                            href={`https://lfstats.com/players/${player.ipl_id.replace(/^#/, '')}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 underline underline-offset-4"
                                        >
                                            lfstats {player.ipl_id}
                                            <ExternalLink className="size-3" />
                                        </a>
                                        .{' '}
                                    </>
                                )}
                                Changes save as you make them.
                            </DialogDescription>
                        </DialogHeader>

                        <fieldset className="flex flex-col gap-3">
                            <legend className="mb-2 text-sm font-medium">
                                MVP by position
                            </legend>
                            {positions.map((position) => (
                                <RatingField
                                    key={position}
                                    player={player}
                                    position={position}
                                    centers={centers}
                                    onChange={onChange}
                                />
                            ))}
                        </fieldset>

                        <PositionsPlayed counts={positionsPlayed ?? {}} />

                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="vip"
                                className="mt-0.5"
                                checked={player.vip}
                                onCheckedChange={(checked) =>
                                    onChange(player, { vip: checked === true })
                                }
                            />
                            <div className="flex flex-col gap-1">
                                <Label htmlFor="vip">
                                    VIP: plays every game
                                </Label>
                                <p className="text-xs text-muted-foreground">
                                    Matchmake and Shuffle always seat them
                                    unless they are on the bench. For travellers
                                    who drove in.
                                </p>
                            </div>
                        </div>

                        <MatchLockField
                            player={player}
                            players={players}
                            onChange={onMatchLockChange}
                        />

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="position-lock">
                                    Position lock
                                </Label>
                                <Select
                                    value={player.modifier ?? NO_LOCK}
                                    onValueChange={(value) =>
                                        onChange(player, {
                                            modifier:
                                                positionLocks.find(
                                                    (lock) =>
                                                        lock.value === value,
                                                )?.value ?? null,
                                        })
                                    }
                                    disabled={
                                        matchPartner(players, player) !==
                                            undefined &&
                                        player.modifier === null
                                    }
                                >
                                    <SelectTrigger
                                        id="position-lock"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NO_LOCK}>
                                            No lock
                                        </SelectItem>
                                        {positionLocks.map((lock) => (
                                            <SelectItem
                                                key={lock.value}
                                                value={lock.value}
                                            >
                                                <span
                                                    className={lock.className}
                                                >
                                                    {lock.label}
                                                </span>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex flex-col gap-2">
                                <Label htmlFor="center">Center</Label>
                                <Select
                                    value={
                                        player.center_id === null
                                            ? ALL_CENTERS
                                            : String(player.center_id)
                                    }
                                    onValueChange={(value) =>
                                        onChange(player, {
                                            center_id:
                                                centers.find(
                                                    (center) =>
                                                        String(center.id) ===
                                                        value,
                                                )?.id ?? null,
                                        })
                                    }
                                >
                                    <SelectTrigger
                                        id="center"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={ALL_CENTERS}>
                                            All Centers
                                        </SelectItem>
                                        {centers.map((center) => (
                                            <SelectItem
                                                key={center.id}
                                                value={String(center.id)}
                                            >
                                                {center.pretty_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {player.ipl_id === null ? null : (
                                    <p className="text-xs text-muted-foreground">
                                        After changing the center, refresh from
                                        lfstats to re-rate them.
                                    </p>
                                )}
                            </div>
                        </div>

                        <DialogFooter>
                            {player.ipl_id === null || player.id < 0 ? null : (
                                <Button
                                    variant="outline"
                                    disabled={isRefreshing}
                                    onClick={() => void refreshPlayer(player)}
                                >
                                    <RefreshCw
                                        className={
                                            isRefreshing
                                                ? 'animate-spin'
                                                : undefined
                                        }
                                    />
                                    {isRefreshing
                                        ? 'Refreshing…'
                                        : 'Refresh from lfstats'}
                                </Button>
                            )}
                            <Button
                                variant="destructive"
                                onClick={() => onDelete(player)}
                            >
                                Delete player
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}

type MatchLockFieldProps = {
    player: Player;
    players: Player[];
    onChange: MatchLockChange;
};

/**
 * Who the player faces in every Matchmake and Shuffle, and optionally the
 * positions they face each other at. A player already locked with someone
 * else is listed but cannot be picked until that lock ends.
 */
function MatchLockField({ player, players, onChange }: MatchLockFieldProps) {
    const partner = matchPartner(players, player);
    const modifier =
        partner === undefined ? null : (player.match_lock?.modifier ?? null);
    const candidates = players
        .filter(
            (candidate) => candidate.id !== player.id && !isPending(candidate),
        )
        .sort((first, second) => first.codename.localeCompare(second.codename));
    const hasNoSharedPosition =
        partner !== undefined && matchPositions(player, partner).length === 0;

    return (
        <section className="flex flex-col gap-2">
            <h3 className="text-sm font-medium">Match lock</h3>
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="flex flex-col gap-2">
                    <Label htmlFor="match-partner">Matched with</Label>
                    <Select
                        value={
                            partner === undefined
                                ? NO_PARTNER
                                : String(partner.id)
                        }
                        onValueChange={(value) =>
                            onChange(
                                player,
                                candidates.find(
                                    (candidate) =>
                                        String(candidate.id) === value,
                                ) ?? null,
                                modifier,
                            )
                        }
                    >
                        <SelectTrigger id="match-partner" className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NO_PARTNER}>No one</SelectItem>
                            {candidates.map((candidate) => {
                                const lockedWith =
                                    candidate.match_lock?.partner_id ===
                                    player.id
                                        ? undefined
                                        : matchPartner(players, candidate);

                                return (
                                    <SelectItem
                                        key={candidate.id}
                                        value={String(candidate.id)}
                                        disabled={lockedWith !== undefined}
                                    >
                                        {candidate.codename}
                                        {lockedWith !== undefined && (
                                            <span className="text-muted-foreground">
                                                (with {lockedWith.codename})
                                            </span>
                                        )}
                                    </SelectItem>
                                );
                            })}
                        </SelectContent>
                    </Select>
                </div>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="match-position">Position for both</Label>
                    <Select
                        disabled={partner === undefined}
                        value={modifier ?? ANY_POSITION}
                        onValueChange={(value) => {
                            if (partner !== undefined) {
                                onChange(
                                    player,
                                    partner,
                                    positionLocks.find(
                                        (lock) => lock.value === value,
                                    )?.value ?? null,
                                );
                            }
                        }}
                    >
                        <SelectTrigger id="match-position" className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ANY_POSITION}>
                                Any position
                            </SelectItem>
                            {positionLocks.map((lock) => (
                                <SelectItem key={lock.value} value={lock.value}>
                                    <span className={lock.className}>
                                        {lock.label}
                                    </span>
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>
            <p className="text-xs text-muted-foreground">
                {partner === undefined
                    ? 'Pick a player to face them in every Matchmake and Shuffle, such as two travellers who came together. They play or sit out together.'
                    : `${player.codename} and ${partner.codename} face each other in every Matchmake and Shuffle, and play or sit out together.`}
            </p>
            {hasNoSharedPosition && (
                <p className="text-xs text-destructive">
                    Their position locks leave no position they can both play,
                    so Matchmake and Shuffle seat them as if they were not
                    matched.
                </p>
            )}
        </section>
    );
}

/**
 * How often the player has played each position in the History, so the
 * operator can see who has had a turn at commander and who never has.
 */
function PositionsPlayed({ counts }: { counts: PositionCounts }) {
    const total = positions.reduce(
        (sum, position) => sum + (counts[position] ?? 0),
        0,
    );

    return (
        <section className="flex flex-col gap-2">
            <h3 className="flex items-baseline justify-between gap-2 text-sm font-medium">
                Positions played
                <span className="text-xs font-normal text-muted-foreground">
                    {total === 0
                        ? 'Not in any saved game yet'
                        : `${total} ${total === 1 ? 'game' : 'games'} in History`}
                </span>
            </h3>
            <ul className="grid grid-cols-5 gap-2">
                {positions.map((position) => (
                    <li
                        key={position}
                        className="flex flex-col items-center gap-1 rounded-md border px-1 py-2"
                    >
                        <img
                            src={`/icons/${position}.svg`}
                            alt=""
                            className="size-6 invert dark:invert-0"
                        />
                        <span className="text-sm font-medium tabular-nums">
                            {counts[position] ?? 0}
                        </span>
                        <span className="text-center text-xs leading-tight text-muted-foreground">
                            {positionLabels[position]}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

type RatingFieldProps = {
    player: Player;
    position: Position;
    centers: Center[];
    onChange: (player: Player, changes: PlayerChanges) => void;
};

function RatingField({
    player,
    position,
    centers,
    onChange,
}: RatingFieldProps) {
    const rating = player.positions.find(
        (entry) => entry.position === position,
    );
    const current = rating?.avg_mvp ?? null;
    const inputId = `rating-${position}`;

    function commit(event: FocusEvent<HTMLInputElement>): void {
        const text = event.currentTarget.value.trim();
        const next = text === '' ? null : Number(text);

        if (
            next !== null &&
            !(Number.isFinite(next) && next >= 0 && next <= 99)
        ) {
            event.currentTarget.value = current === null ? '' : String(current);

            return;
        }

        if (next !== current) {
            onChange(player, { ratings: { [position]: next } });
        }
    }

    function blurOnEnter(event: KeyboardEvent<HTMLInputElement>): void {
        if (event.key === 'Enter') {
            event.currentTarget.blur();
        }
    }

    return (
        <div className="grid grid-cols-[2rem_1fr_6rem] items-center gap-3">
            <img
                src={`/icons/${position}.svg`}
                alt=""
                className="size-8 invert dark:invert-0"
            />
            <div className="flex flex-col">
                <Label htmlFor={inputId}>{positionLabels[position]}</Label>
                <span className="text-xs text-muted-foreground">
                    {rating === undefined
                        ? 'Unrated'
                        : rating.games > 0
                          ? `lfstats, ${rating.games} games${ratingSource(rating, centers)}`
                          : 'Estimate'}
                </span>
            </div>
            <Input
                key={`${position}-${current}`}
                id={inputId}
                type="number"
                inputMode="decimal"
                step="0.1"
                min="0"
                max="99"
                placeholder="—"
                defaultValue={current ?? ''}
                onBlur={commit}
                onKeyDown={blurOnEnter}
            />
        </div>
    );
}

/**
 * Where an lfstats rating's games were played: the player's center once they have
 * enough games there at the position, otherwise every center.
 */
function ratingSource(rating: PlayerRating, centers: Center[]): string {
    const center = centers.find((entry) => entry.id === rating.center_id);

    return center === undefined ? ', all centers' : ` at ${center.pretty_name}`;
}
