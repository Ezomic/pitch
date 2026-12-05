<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Scout;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ScoutPolicy
{
    public function manage(User $user, Scout $scout): Response
    {
        return $scout->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
