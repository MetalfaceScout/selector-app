<?php

namespace App;

/**
 * A player role in SM5.
 *
 * The backing values are the same position names the lfstats API uses
 * (`commander_avg_mvp`, `by_position[].position`), so `Position::from('medic')`
 * is the entire lfstats mapping.
 */
enum Position: string
{
    case Commander = 'commander';
    case Heavy = 'heavy';
    case Scout = 'scout';
    case Ammo = 'ammo';
    case Medic = 'medic';

    public function label(): string
    {
        return match ($this) {
            self::Commander => 'Commander',
            self::Heavy => 'Heavy Weapons',
            self::Scout => 'Scout',
            self::Ammo => 'Ammo Carrier',
            self::Medic => 'Medic',
        };
    }

    public function icon(): string
    {
        return "icons/{$this->value}.svg";
    }
}
