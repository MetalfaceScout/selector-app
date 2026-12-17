import { InfoTip } from '@/components/info-tip';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Center } from '@/types';

/** Select items cannot have an empty value, so this stands in for null. */
const ALL_CENTERS = 'all';

type MainCenterSelectProps = {
    centers: Center[];
    value: number | null;
    onChange: (centerId: number | null) => void;
};

export function MainCenterSelect({
    centers,
    value,
    onChange,
}: MainCenterSelectProps) {
    return (
        <div className="flex flex-col gap-2">
            <div className="flex items-center">
                <Label htmlFor="main-center">Main center</Label>
                <InfoTip topic="Main center">
                    Players you add get this center. MVP depends on the arena,
                    so their lfstats ratings come from games here at each
                    position they have played here 5 times. Players already on
                    the board keep their center.
                </InfoTip>
            </div>
            <Select
                value={value === null ? ALL_CENTERS : String(value)}
                onValueChange={(selected) =>
                    onChange(selected === ALL_CENTERS ? null : Number(selected))
                }
            >
                <SelectTrigger id="main-center" className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL_CENTERS}>All Centers</SelectItem>
                    {centers.map((center) => (
                        <SelectItem key={center.id} value={String(center.id)}>
                            {center.pretty_name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
