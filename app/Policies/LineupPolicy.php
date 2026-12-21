<?php

namespace App\Policies;

use App\Models\Lineup;
use App\Models\User;

class LineupPolicy
{
    /**
     * Determine whether the user can delete (undo) the lineup.
     */
    public function delete(User $user, Lineup $lineup): bool
    {
        return $lineup->user()->is($user);
    }
}
