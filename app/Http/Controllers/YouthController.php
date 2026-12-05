<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Season\EnsureSeason;
use App\Actions\Season\Standings;
use App\Actions\Youth\LoanOut;
use App\Actions\Youth\PromoteYouth;
use App\Actions\Youth\RecallLoan;
use App\Models\Fixture;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class YouthController extends Controller
{
    public function index(Request $request, EnsureSeason $ensureSeason, Standings $standings): Response
    {
        $user = $this->user($request);
        $season = $ensureSeason->handle($user);

        $prospects = Player::query()
            ->where('career_id', $user->currentCareerId())
            ->where('is_youth', true)
            ->orderByDesc('potential')
            ->orderByDesc('age')
            ->get();

        $teams = Team::query()->where('is_youth', true)->get()->keyBy('id');

        return Inertia::render('Youth', [
            'prospects' => $prospects->map(fn (Player $player) => [
                'id' => $player->id,
                'name' => $player->name,
                'position' => $player->position->value,
                'age' => $player->age,
                'overall' => $player->overall(),
                'potential' => $player->potential,
                'promotable' => $player->isPromotable() && ! $player->on_loan,
                'onLoan' => $player->on_loan,
                'loanWeeks' => $player->loan_weeks_remaining,
                'trainingFocus' => $player->training_focus,
                'attributes' => [
                    'vision' => $player->vision,
                    'passing' => $player->passing,
                    'dribbling' => $player->dribbling,
                    'finishing' => $player->finishing,
                    'tackling' => $player->tackling,
                    'pace' => $player->pace,
                ],
                'fitness' => $player->fitness,
                'form' => $player->form,
            ])->all(),
            'leagueTable' => $standings->handle($season, youth: true),
            'fixtures' => $season->fixtures()->where('youth', true)->orderBy('matchday')->get()
                ->map(fn (Fixture $fixture) => [
                    'id' => $fixture->id,
                    'opponent' => $teams->get($fixture->away_team_id)->name,
                    'played' => $fixture->played,
                    'goalsFor' => $fixture->home_goals,
                    'goalsAgainst' => $fixture->away_goals,
                ])->all(),
        ]);
    }

    public function promote(Player $player, PromoteYouth $promoteYouth): RedirectResponse
    {
        $this->authorize('promote', $player);

        $promoteYouth->handle($player);

        return to_route('youth.index');
    }

    public function loan(Player $player, LoanOut $loanOut): RedirectResponse
    {
        $this->authorize('loanOut', $player);

        $loanOut->handle($player);

        return to_route('youth.index');
    }

    public function recall(Player $player, RecallLoan $recallLoan): RedirectResponse
    {
        $this->authorize('recall', $player);

        $recallLoan->handle($player);

        return to_route('youth.index');
    }

    public function focus(Request $request, Player $player): RedirectResponse
    {
        $this->authorize('coachYouth', $player);

        $data = $request->validate([
            'focus' => ['nullable', Rule::in(Player::ATTRIBUTES)],
        ]);

        $player->update(['training_focus' => $data['focus'] ?? null]);

        return to_route('youth.index');
    }
}
