<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Player;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TrainingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        $seniors = Player::query()
            ->where('career_id', $user->currentCareerId())
            ->where('is_youth', false)
            ->orderByDesc('potential')
            ->orderBy('name')
            ->get();

        return Inertia::render('Training', [
            'players' => $seniors->map(fn (Player $player) => [
                'id' => $player->id,
                'name' => $player->name,
                'position' => $player->position->value,
                'age' => $player->age,
                'overall' => $player->overall(),
                'potential' => $player->potential,
                'fitness' => $player->fitness,
                'trainingFocus' => $player->training_focus,
                'atCeiling' => $player->overall() >= min(99, $player->potential),
                'attributes' => [
                    'vision' => $player->vision,
                    'passing' => $player->passing,
                    'dribbling' => $player->dribbling,
                    'finishing' => $player->finishing,
                    'tackling' => $player->tackling,
                    'pace' => $player->pace,
                ],
            ])->all(),
        ]);
    }

    public function focus(Request $request, Player $player): RedirectResponse
    {
        $this->authorize('train', $player);

        $data = $request->validate([
            'focus' => ['nullable', Rule::in(Player::ATTRIBUTES)],
        ]);

        $player->update(['training_focus' => $data['focus'] ?? null]);

        return to_route('training.index');
    }
}
