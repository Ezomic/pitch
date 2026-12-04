<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LiveMatch;
use App\Models\User;

class LiveMatchPolicy
{
    public function play(User $user, LiveMatch $match): bool
    {
        return $match->user_id === $user->id;
    }
}
