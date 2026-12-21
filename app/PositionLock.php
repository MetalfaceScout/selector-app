<?php

namespace App;

/**
 * Restricts which positions the matchmaker may give a player.
 *
 * Stored in `players.modifier`; NULL means the player is not locked. Each lock
 * stands for a set of positions (3 Hit is Commander or Heavy, Resupply is Ammo or
 * Medic), so it works for any gametype. The TypeScript matchmaker owns that
 * mapping in `resources/js/domain/position-locks.ts`.
 */
enum PositionLock: string
{
    case ThreeHit = '3hit';
    case OneHit = '1hit';
    case Resupply = 'resupply';
    case Commander = 'commander';
    case Heavy = 'heavy';
    case Scout = 'scout';
    case Ammo = 'ammo';
    case Medic = 'medic';
}
