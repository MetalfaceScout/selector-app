import type { Position, PositionLock } from '@/types';

export type PositionLockOption = {
    value: PositionLock;
    label: string;
    /** The positions a locked player may be given, in any gametype. */
    positions: Position[];
    /** Text colour for the player's codename, as the old app showed it. */
    className: string;
};

export const positionLocks: PositionLockOption[] = [
    {
        value: '3hit',
        label: '3 Hit',
        positions: ['commander', 'heavy'],
        className: 'text-red-500',
    },
    {
        value: '1hit',
        label: '1 Hit',
        positions: ['scout', 'ammo', 'medic'],
        className: 'text-yellow-500',
    },
    {
        value: 'resupply',
        label: 'Resupply',
        positions: ['ammo', 'medic'],
        className: 'text-blue-500',
    },
    {
        value: 'commander',
        label: 'Commander',
        positions: ['commander'],
        className: 'text-green-500',
    },
    {
        value: 'heavy',
        label: 'Heavy',
        positions: ['heavy'],
        className: 'text-purple-500',
    },
    {
        value: 'scout',
        label: 'Scout',
        positions: ['scout'],
        className: 'text-pink-500',
    },
    {
        value: 'ammo',
        label: 'Ammo',
        positions: ['ammo'],
        className: 'text-cyan-500',
    },
    {
        value: 'medic',
        label: 'Medic',
        positions: ['medic'],
        className: 'text-orange-500',
    },
];

export function findPositionLock(
    value: PositionLock | null,
): PositionLockOption | undefined {
    return positionLocks.find((lock) => lock.value === value);
}
