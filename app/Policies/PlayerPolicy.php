<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Player;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A player the manager cannot act on is reported as missing rather than
 * forbidden, so another club's squad cannot be probed by id.
 */
class PlayerPolicy
{
    public function train(User $user, Player $player): Response
    {
        return $this->owns($user, $player) && ! $player->is_youth
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function promote(User $user, Player $player): Response
    {
        return $this->owns($user, $player) && ! $player->on_loan
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function loanOut(User $user, Player $player): Response
    {
        return $this->coachYouth($user, $player);
    }

    public function recall(User $user, Player $player): Response
    {
        return $this->owns($user, $player)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function coachYouth(User $user, Player $player): Response
    {
        return $this->owns($user, $player) && $player->is_youth
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    private function owns(User $user, Player $player): bool
    {
        return $player->user_id === $user->id;
    }
}
