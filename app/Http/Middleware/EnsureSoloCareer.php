<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The solo game works on "the current career's season and squad". In a league
 * that season is shared by every member, so letting the owner advance, reset or
 * build a solo season there would play or wipe it for everyone.
 */
class EnsureSoloCareer
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $career = $user->currentCareer();

            if ($career->isLeague()) {
                return to_route('league.show', $career);
            }
        }

        return $next($request);
    }
}
