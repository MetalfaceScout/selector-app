import { InfoTip } from '@/components/info-tip';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { matchmakerSettings } from '@/domain/matchmaker';
import type { MatchmakeMode } from '@/domain/matchmaker';

const matchmakers: {
    value: MatchmakeMode;
    label: string;
    description: string;
}[] = [
    {
        value: 'head-to-head',
        label: 'Close matchups',
        description: `Players of similar strength face each other, within ${matchmakerSettings.closeMatchup} MVP where the players allow it. Each pair gets a random position.`,
    },
    {
        value: 'team-totals',
        label: 'Even team totals',
        description:
            'Random positions, with the teams balanced on their totals. More variety in who faces whom; suits a group of experienced players.',
    },
];

type MatchmakerSelectProps = {
    value: MatchmakeMode;
    onChange: (mode: MatchmakeMode) => void;
};

export function MatchmakerSelect({ value, onChange }: MatchmakerSelectProps) {
    const selected = matchmakers.find((option) => option.value === value);

    return (
        <div className="flex flex-col gap-2">
            <div className="flex items-center">
                <Label htmlFor="matchmaker">Matchmaker</Label>
                <InfoTip topic="Matchmaker">{selected?.description}</InfoTip>
            </div>
            <Select
                value={value}
                onValueChange={(choice) => {
                    const option = matchmakers.find(
                        (candidate) => candidate.value === choice,
                    );

                    if (option !== undefined) {
                        onChange(option.value);
                    }
                }}
            >
                <SelectTrigger id="matchmaker" className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {matchmakers.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
