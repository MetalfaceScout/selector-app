import { useState } from 'react';
import type { FormEvent } from 'react';
import { InfoTip } from '@/components/info-tip';
import InputError from '@/components/input-error';
import { LfstatsMatches } from '@/components/lfstats-matches';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLfstatsSearch } from '@/hooks/use-lfstats-search';
import type { LfstatsMatch } from '@/types';

/** Each resolves to an error message if the player could not be added. */
type AddPlayerFormProps = {
    boardIplIds: Set<string>;
    onAdd: (codename: string) => Promise<string | undefined>;
    onAddFromLfstats: (match: LfstatsMatch) => Promise<string | undefined>;
};

/**
 * One field for both ways of adding a player: pick an lfstats match to bring
 * their ratings along, or press Add for a new player rated by hand.
 */
export function AddPlayerForm({
    boardIplIds,
    onAdd,
    onAddFromLfstats,
}: AddPlayerFormProps) {
    const [codename, setCodename] = useState('');
    const [error, setError] = useState<string>();
    const search = useLfstatsSearch(codename);

    /**
     * Clear the field at once; if adding fails, show why and put back what
     * was typed, unless the operator has started typing something else.
     */
    async function add(
        adding: () => Promise<string | undefined>,
        typed: string,
    ): Promise<void> {
        setError(undefined);
        setCodename('');

        const failure = await adding();

        if (failure !== undefined) {
            setError(failure);
            setCodename((current) => (current === '' ? typed : current));
        }
    }

    async function submit(event: FormEvent<HTMLFormElement>): Promise<void> {
        event.preventDefault();

        const trimmed = codename.trim();

        if (trimmed.length < 3 || trimmed.length > 15) {
            setError('Codenames are 3 to 15 characters.');

            return;
        }

        await add(() => onAdd(trimmed), trimmed);
    }

    return (
        <div className="flex flex-col gap-2">
            <form
                className="flex flex-col gap-2"
                onSubmit={(event) => void submit(event)}
            >
                <div className="flex items-center">
                    <Label htmlFor="codename">Add player</Label>
                    <InfoTip topic="Add player">
                        Pick an lfstats match to bring their ratings, or press
                        Add for a new player.
                    </InfoTip>
                </div>
                <div className="flex gap-2">
                    <Input
                        id="codename"
                        value={codename}
                        maxLength={15}
                        autoComplete="off"
                        placeholder="Codename"
                        aria-invalid={error !== undefined}
                        onChange={(event) => setCodename(event.target.value)}
                    />
                    <Button type="submit">Add</Button>
                </div>
                <InputError message={error} />
            </form>
            <LfstatsMatches
                search={search}
                boardIplIds={boardIplIds}
                onAdd={(match) =>
                    void add(() => onAddFromLfstats(match), codename)
                }
            />
        </div>
    );
}
