<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Squad\AssignKeeper;
use App\Actions\Squad\AssignSetPieceTaker;
use App\Actions\Squad\AssignSquadSlot;
use App\Actions\Squad\CompareSetups;
use App\Actions\Squad\EnsureSquad;
use App\Actions\Squad\EvaluateSquad;
use App\Actions\Squad\MarginalValue;
use App\Http\Requests\AssignSquadSlotRequest;
use App\Models\Player;
use App\Models\SquadPlayer;
use App\Presenters\SquadPresenter;
use App\Sim\Domain\Zone;
use App\Sim\Engine\Formation;
use App\Sim\Engine\Mentality;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SquadController extends Controller
{
    public function edit(Request $request, EnsureSquad $ensureSquad, EvaluateSquad $evaluateSquad, SquadPresenter $presenter): Response
    {
        $squad = $ensureSquad->handle($this->user($request))->load('assignments.player', 'goalkeeper', 'setPieceTaker');

        return Inertia::render('Squad', $presenter->edit($squad, $evaluateSquad->handle($squad)));
    }

    public function whatIf(Request $request, EnsureSquad $ensureSquad, MarginalValue $marginalValue): Response
    {
        $squad = $ensureSquad->handle($this->user($request));

        return Inertia::render('SquadWhatIf', [
            'marginal' => $marginalValue->handle($squad),
        ]);
    }

    public function compare(Request $request, EnsureSquad $ensureSquad, CompareSetups $compareSetups, SquadPresenter $presenter): Response
    {
        $squad = $ensureSquad->handle($this->user($request));

        $formations = array_keys(Formation::all());
        $mentalities = array_column(Mentality::cases(), 'value');

        $data = $request->validate([
            'formationA' => ['nullable', Rule::in($formations)],
            'mentalityA' => ['nullable', Rule::in($mentalities)],
            'formationB' => ['nullable', Rule::in($formations)],
            'mentalityB' => ['nullable', Rule::in($mentalities)],
        ]);

        $setup = [
            'formationA' => $data['formationA'] ?? $squad->formation,
            'mentalityA' => $data['mentalityA'] ?? $squad->mentality,
            'formationB' => $data['formationB'] ?? '442',
            'mentalityB' => $data['mentalityB'] ?? 'attacking',
        ];

        return Inertia::render('SquadCompare', $presenter->compare($setup, $compareSetups->handle(
            $squad,
            $setup['formationA'],
            $setup['mentalityA'],
            $setup['formationB'],
            $setup['mentalityB'],
        )));
    }

    public function assign(
        AssignSquadSlotRequest $request,
        EnsureSquad $ensureSquad,
        AssignSquadSlot $assignSquadSlot,
    ): RedirectResponse {
        $squad = $ensureSquad->handle($this->user($request));

        $assignSquadSlot->handle($squad, $request->slot(), $request->playerId());

        return to_route('squad.edit');
    }

    public function tactics(Request $request, EnsureSquad $ensureSquad): RedirectResponse
    {
        $formations = [...array_keys(Formation::all()), Formation::CUSTOM_ID];

        $data = $request->validate([
            'formation' => ['required', Rule::in($formations)],
            'mentality' => ['required', Rule::in(array_column(Mentality::cases(), 'value'))],
        ]);

        $squad = $ensureSquad->handle($this->user($request));

        // Switching to a custom shape starts from the current preset's layout, so
        // the editor opens on a valid eleven the user can then rearrange.
        if ($data['formation'] === Formation::CUSTOM_ID && $squad->custom_formation === null) {
            $squad->forceFill(['custom_formation' => $squad->formationObject()->placements()])->save();
        }

        $squad->update($data);

        return to_route('squad.edit');
    }

    public function customize(Request $request, EnsureSquad $ensureSquad): RedirectResponse
    {
        $data = $request->validate([
            'placements' => ['required', 'array', 'size:10'],
            'placements.*.slot' => ['required', 'integer', 'min:1', 'max:10'],
            'placements.*.x' => ['required', 'integer', 'min:1', 'max:'.Zone::MAX_X],
            'placements.*.y' => ['required', 'integer', 'min:0', 'max:'.Zone::MAX_Y],
        ]);

        $placements = [];
        foreach ($data['placements'] as $placement) {
            $placements[(int) $placement['slot']] = [(int) $placement['x'], (int) $placement['y']];
        }

        $ensureSquad->handle($this->user($request))->forceFill([
            'formation' => Formation::CUSTOM_ID,
            'custom_formation' => $placements,
        ])->save();

        return to_route('squad.edit');
    }

    public function role(Request $request, EnsureSquad $ensureSquad): RedirectResponse
    {
        $data = $request->validate([
            'slot' => ['required', 'integer'],
            'role' => ['nullable', Rule::in(array_keys(SquadPlayer::ROLES))],
        ]);

        $ensureSquad->handle($this->user($request))
            ->assignments()
            ->where('slot', $data['slot'])
            ->update(['role' => $data['role'] ?? null]);

        return to_route('squad.edit');
    }

    public function keeper(Request $request, EnsureSquad $ensureSquad, AssignKeeper $assignKeeper): RedirectResponse
    {
        $data = $request->validate([
            'player_id' => ['required', 'integer'],
        ]);

        $squad = $ensureSquad->handle($this->user($request));
        $assignKeeper->handle($squad, Player::findOrFail((int) $data['player_id']));

        return to_route('squad.edit');
    }

    public function setPieces(Request $request, EnsureSquad $ensureSquad, AssignSetPieceTaker $assignSetPieceTaker): RedirectResponse
    {
        $data = $request->validate([
            'player_id' => ['required', 'integer'],
        ]);

        $squad = $ensureSquad->handle($this->user($request));
        $assignSetPieceTaker->handle($squad, Player::findOrFail((int) $data['player_id']));

        return to_route('squad.edit');
    }
}
