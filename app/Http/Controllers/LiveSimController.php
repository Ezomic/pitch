<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LiveSim\AdvanceMatch;
use App\Actions\LiveSim\ReplayMatch;
use App\Actions\LiveSim\SetFormation;
use App\Actions\LiveSim\SetMentality;
use App\Actions\LiveSim\StartMatch;
use App\Actions\LiveSim\Substitute;
use App\Actions\Squad\EnsureSquad;
use App\Http\Requests\LiveSim\SetFormationRequest;
use App\Http\Requests\LiveSim\SetMentalityRequest;
use App\Http\Requests\LiveSim\SubstituteRequest;
use App\Models\Fixture;
use App\Models\LiveMatch;
use App\Models\Player;
use App\Models\Squad;
use App\Models\User;
use App\Presenters\LiveSimPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LiveSimController extends Controller
{
    /**
     * Resume the match already in progress, or start one when there is none.
     * A plain page load must never kick off a fresh match: refreshing mid-game
     * used to abandon it and start another, losing the match being played.
     */
    public function show(Request $request, EnsureSquad $ensureSquad, StartMatch $start, LiveSimPresenter $presenter): Response
    {
        $user = $this->user($request);
        $squad = $ensureSquad->handle($user);
        $match = LiveMatch::inProgressFor($user) ?? $this->kickOff($user, $squad, $start);

        return Inertia::render('LiveSim', $presenter->page($user, $squad, $match, null));
    }

    /**
     * Watch a finished match again, re-simulated from its seed. Nothing is
     * written back: the stored match and its fixture are left exactly as they
     * were, so a replay can be run as often as you like.
     */
    public function replay(Request $request, LiveMatch $match, EnsureSquad $ensureSquad, ReplayMatch $replay, LiveSimPresenter $presenter): Response
    {
        $this->authorize('play', $match);
        $user = $this->user($request);

        abort_unless($match->status === LiveMatch::FINISHED, 404);

        return Inertia::render('LiveSim', $presenter->page($user, $ensureSquad->handle($user), $match, $replay->handle($match)));
    }

    /**
     * Deliberately walk away from the current match and kick off a friendly.
     * The league fixture is not restarted this way: it is played once, for real.
     */
    public function store(Request $request, EnsureSquad $ensureSquad, StartMatch $start): RedirectResponse
    {
        $user = $this->user($request);
        $start->handle($user, $ensureSquad->handle($user));

        return to_route('play.show');
    }

    /**
     * The manager's own league fixture when one is due, so playing it out is
     * what /play does by default; a friendly otherwise. The league match used to
     * be played in a different engine entirely, at a different URL.
     */
    private function kickOff(User $user, Squad $squad, StartMatch $start): LiveMatch
    {
        $fixture = Fixture::dueFor($user);

        return $fixture instanceof Fixture
            ? $start->forFixture($user, $squad, $fixture)
            : $start->handle($user, $squad);
    }

    public function advance(Request $request, LiveMatch $match, AdvanceMatch $advance): JsonResponse
    {
        $this->authorize('play', $match);
        $chunk = max(6, min(120, (int) $request->integer('ticks', 30)));

        return response()->json($advance->handle($match, $chunk));
    }

    public function sub(SubstituteRequest $request, LiveMatch $match, Substitute $substitute): JsonResponse
    {
        $player = Player::query()->selectableFor($this->user($request)->currentCareerId())
            ->where('id', $request->integer('player_id'))->firstOrFail();
        $substitute->handle($match, $request->integer('out_slot'), $player);

        return response()->json(['subsRemaining' => $match->subs_remaining]);
    }

    public function mentality(SetMentalityRequest $request, LiveMatch $match, SetMentality $setMentality): JsonResponse
    {
        $mentality = $request->mentality();

        $setMentality->handle($match, $mentality);

        return response()->json(['mentality' => $mentality->value]);
    }

    public function formation(SetFormationRequest $request, LiveMatch $match, SetFormation $setFormation): JsonResponse
    {
        $formation = $request->formation();

        $setFormation->handle($match, $formation);

        return response()->json(['formation' => $formation->id]);
    }
}
