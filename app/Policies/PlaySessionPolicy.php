<?php

namespace App\Policies;

use App\Models\PlaySession;
use App\Models\User;

class PlaySessionPolicy
{
    /**
     * Determine whether the user can update (end) the session.
     */
    public function update(User $user, PlaySession $playSession): bool
    {
        return $playSession->user()->is($user);
    }
}
