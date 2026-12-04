<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Career;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CareerPolicy
{
    /** Switch to, rename or delete a save: only the manager who started it. */
    public function manage(User $user, Career $career): bool
    {
        return $career->user_id === $user->id;
    }

    /** Only a seated manager sees a league, and only their own. */
    public function participate(User $user, Career $career): Response
    {
        if (! $career->isLeague()) {
            return Response::denyAsNotFound();
        }

        return $career->seatFor($user) !== null ? Response::allow() : Response::deny();
    }

    /** Invitations, removals and the round cadence belong to the league's owner. */
    public function administer(User $user, Career $career): Response
    {
        $seated = $this->participate($user, $career);

        if ($seated->denied()) {
            return $seated;
        }

        return $career->seatFor($user)?->isOwner() === true ? Response::allow() : Response::deny();
    }
}
