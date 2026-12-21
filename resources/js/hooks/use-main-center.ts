import { useRemember } from '@inertiajs/react';
import { toast } from 'sonner';
import { sendJson } from '@/lib/request';
import { update } from '@/routes/main-center';

/**
 * The arena the operator runs games at. Changing it shows at once and is
 * saved straight away; if the save fails, the old center comes back.
 */
export function useMainCenter(initialCenterId: number | null) {
    const [mainCenterId, setMainCenterId] = useRemember(
        initialCenterId,
        'selector-main-center',
    );

    async function changeMainCenter(centerId: number | null): Promise<void> {
        const previousCenterId = mainCenterId;
        setMainCenterId(centerId);

        try {
            await sendJson(update(), { center_id: centerId });
        } catch {
            setMainCenterId(previousCenterId);
            toast.error("Couldn't change the main center.");
        }
    }

    return { mainCenterId, changeMainCenter };
}
