<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Season\AdvanceWeek;
use App\Actions\Season\EnsureSeason;
use App\Actions\Season\PlayPreseason;
use App\Actions\Season\RolloverSeason;
use App\Actions\Season\ScoutOpponent;
use App\Actions\Squad\EnsureSquad;
use App\Actions\Squad\SimulateMatch;
use App\Models\Fixture;
use App\Models\Team;
use App\Presenters\SeasonPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SeasonController extends Controller
{
    public function show(Request $request, EnsureSeason $ensureSeason, SeasonPresenter $presenter): Response
    {
        $user = $this->user($request);

        return Inertia::render('Season', $presenter->show($user, $ensureSeason->handle($user)));
    }

    public function advance(Request $request, EnsureSeason $ensureSeason, AdvanceWeek $advanceWeek): RedirectResponse
    {
        $season = $ensureSeason->handle($this->user($request));

        // The user must play their own fixture live before the season rolls on.
        if ($season->dueUserFixture() === null) {
            $advanceWeek->handle($season);
        }

        return to_route('season.show');
    }

    public function scout(
        Request $request,
        Fixture $fixture,
        EnsureSeason $ensureSeason,
        EnsureSquad $ensureSquad,
        ScoutOpponent $scoutOpponent,
    ): Response {
        $user = $this->user($request);
        $season = $ensureSeason->handle($user);

        abort_unless($fixture->season_id === $season->id && $fixture->involvesUser() && ! $fixture->played, 404);

        $opponent = Team::findOrFail($fixture->userIsHome() ? $fixture->away_team_id : $fixture->home_team_id);
        $scout = $scoutOpponent->handle($ensureSquad->handle($user), $opponent);

        return Inertia::render('Scout', [
            'opponentName' => $opponent->name,
            'style' => $opponent->style,
            'home' => $fixture->userIsHome(),
            'opponent' => $scout['opponent'],
            'matchup' => $scout['matchup'],
        ]);
    }

    public function friendlies(Request $request, EnsureSeason $ensureSeason, PlayPreseason $playPreseason): RedirectResponse
    {
        $playPreseason->handle($ensureSeason->handle($this->user($request)));

        return to_route('season.show');
    }

    public function reset(Request $request, EnsureSeason $ensureSeason): RedirectResponse
    {
        $ensureSeason->handle($this->user($request))->delete();

        return to_route('season.show');
    }

    public function rollover(Request $request, EnsureSeason $ensureSeason, RolloverSeason $rolloverSeason): RedirectResponse
    {
        $season = $ensureSeason->handle($this->user($request));

        // Only roll over once the campaign is done: no unplayed senior fixtures left.
        if ($season->fixtures()->where('youth', false)->where('played', false)->doesntExist()) {
            $rolloverSeason->handle($season);
        }

        return to_route('season.show');
    }

    public function report(
        Request $request,
        Fixture $fixture,
        EnsureSeason $ensureSeason,
        EnsureSquad $ensureSquad,
        SimulateMatch $simulateMatch,
    ): Response {
        $user = $this->user($request);
        $season = $ensureSeason->handle($user);

        abort_unless($fixture->season_id === $season->id && $fixture->involvesUser() && $fixture->played, 404);

        $opponent = Team::findOrFail($fixture->userIsHome() ? $fixture->away_team_id : $fixture->home_team_id);
        $report = $simulateMatch->handle($ensureSquad->handle($user), $fixture->seed, $opponent->setup());

        return Inertia::render('Match', [
            'seed' => $fixture->seed,
            'report' => $report->toArray(),
            'opponentName' => $opponent->name,
            'hideReseed' => true,
        ]);
    }
}
