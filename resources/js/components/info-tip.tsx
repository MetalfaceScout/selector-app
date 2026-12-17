import { Info } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';

type InfoTipProps = {
    /** The field the help is about, read out as "About {topic}". */
    topic: string;
    children: ReactNode;
};

/**
 * A small "i" button that opens and closes a help bubble. Tapping it again,
 * tapping elsewhere or pressing Escape closes it. A popover rather than a
 * tooltip: tooltips open on hover, which a touchscreen does not have.
 */
export function InfoTip({ topic, children }: InfoTipProps) {
    return (
        <Popover>
            <PopoverTrigger asChild>
                {/* A full-size tap target. Negative vertical margins keep the label row short; the left
                    margin keeps its hover background clear of the label text. */}
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`About ${topic}`}
                    className="-my-2.5 ml-1 text-muted-foreground data-[state=open]:text-foreground"
                >
                    <Info />
                </Button>
            </PopoverTrigger>
            <PopoverContent side="right" align="start" className="text-sm">
                {children}
            </PopoverContent>
        </Popover>
    );
}
