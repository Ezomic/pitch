<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Models\Player;
use App\Models\Squad;
use App\Models\SquadPlayer;
use App\Sim\Domain\Position;
use App\Sim\Engine\Formation;
use App\Sim\Engine\Mentality;
use App\Sim\Squad\SquadProfile;

/** The props of the squad screens: the team sheet and the setup comparison. */
class SquadPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function edit(Squad $squad, SquadProfile $profile): array
    {
        $spent = (int) $squad->assignments->sum(fn ($assignment) => $assignment->player->value());

        return [
            'squad' => [
                'id' => $squad->id,
                'name' => $squad->name,
                'slots' => $this->slots($squad),
                'budget' => $squad->budget,
                'spent' => $spent,
                'remaining' => $squad->budget - $spent,
                'formation' => $squad->formation,
                'mentality' => $squad->mentality,
                'goalkeeperId' => $squad->goalkeeper_id,
                'setPieceTakerId' => $squad->set_piece_taker_id,
                'isCustom' => $squad->formation === Formation::CUSTOM_ID,
            ],
            'keepers' => $this->keepers($squad),
            'takers' => $this->takers($squad),
            'pool' => $this->pool($squad),
            'profile' => $this->profile($profile),
            'formations' => [
                ...$this->formations(),
                ['id' => Formation::CUSTOM_ID, 'name' => 'Custom'],
            ],
            'mentalities' => $this->mentalities(),
            'roles' => array_map(
                fn (string $role) => ['id' => $role, 'name' => ucwords(str_replace('_', ' ', $role))],
                array_keys(SquadPlayer::ROLES),
            ),
        ];
    }

    /**
     * @param  array{formationA: string, mentalityA: string, formationB: string, mentalityB: string}  $setup
     * @param  array{a: array<string, float>, b: array<string, float>}  $profiles
     * @return array<string, mixed>
     */
    public function compare(array $setup, array $profiles): array
    {
        return [
            'setup' => $setup,
            'profiles' => $profiles,
            'formations' => $this->formations(),
            'mentalities' => $this->mentalities(),
        ];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function formations(): array
    {
        return array_values(array_map(
            fn (Formation $formation) => ['id' => $formation->id, 'name' => $formation->name],
            Formation::all(),
        ));
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function mentalities(): array
    {
        return array_map(
            fn (Mentality $mentality) => ['id' => $mentality->value, 'name' => $mentality->label()],
            Mentality::cases(),
        );
    }

    /**
     * The goalkeepers the user can pick between, ranked by shot-stopping.
     *
     * @return list<array<string, mixed>>
     */
    private function keepers(Squad $squad): array
    {
        $keepers = [];
        foreach (Player::query()
            ->selectableFor($squad->career_id)
            ->where('position', Position::Goalkeeper)
            ->orderByDesc('handling')
            ->get() as $keeper) {
            $keepers[] = [
                'id' => $keeper->id,
                'name' => $keeper->name,
                'age' => $keeper->age,
                'handling' => $keeper->handling,
                'value' => $keeper->value(),
                'fitness' => $keeper->fitness,
                'form' => $keeper->form,
            ];
        }

        return $keepers;
    }

    /**
     * The outfielders the user can nominate to take set pieces, best delivery first.
     *
     * @return list<array<string, mixed>>
     */
    private function takers(Squad $squad): array
    {
        $takers = [];
        foreach (Player::query()
            ->selectableFor($squad->career_id)
            ->where('position', '!=', Position::Goalkeeper)
            ->orderByRaw('(passing + finishing) desc')
            ->get() as $taker) {
            $takers[] = [
                'id' => $taker->id,
                'name' => $taker->name,
                'rating' => $taker->setPieceRating(),
            ];
        }

        return $takers;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function slots(Squad $squad): array
    {
        $bySlot = $squad->assignments->keyBy('slot');

        $slots = [];
        foreach ($squad->formationObject()->layout as $slot => [$zone, $position]) {
            $assignment = $bySlot->get($slot);
            $player = $assignment?->player;

            $slots[] = [
                'slot' => $slot,
                'zone' => ['x' => $zone->x, 'y' => $zone->y],
                'position' => $position->value,
                'player' => $player !== null ? $this->player($player) : null,
                'role' => $assignment?->role,
            ];
        }

        return $slots;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pool(Squad $squad): array
    {
        $assignedSlot = $squad->assignments->keyBy('player_id');

        $players = Player::query()
            ->selectableFor($squad->career_id)
            ->where('position', '!=', Position::Goalkeeper)
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        // The user's own injured or suspended players are shown too, greyed out.
        $unavailable = Player::query()
            ->where('career_id', $squad->career_id)
            ->where('is_youth', false)
            ->where(fn ($query) => $query->where('injured_weeks', '>', 0)->orWhere('suspended_weeks', '>', 0))
            ->orderBy('name')
            ->get();

        $pool = [];
        foreach ($players->concat($unavailable) as $player) {
            $pool[] = [
                ...$this->player($player),
                'slot' => $assignedSlot->get($player->id)?->slot,
            ];
        }

        return $pool;
    }

    /**
     * @return array<string, mixed>
     */
    private function player(Player $player): array
    {
        return [
            'id' => $player->id,
            'name' => $player->name,
            'position' => $player->position->value,
            'age' => $player->age,
            'vision' => $player->vision,
            'passing' => $player->passing,
            'dribbling' => $player->dribbling,
            'finishing' => $player->finishing,
            'tackling' => $player->tackling,
            'pace' => $player->pace,
            'value' => $player->value(),
            'fitness' => $player->fitness,
            'form' => $player->form,
            'trait' => $player->trait,
            'injuredWeeks' => $player->injured_weeks,
            'suspendedWeeks' => $player->suspended_weeks,
        ];
    }

    /**
     * @return array<string, float>
     */
    private function profile(SquadProfile $profile): array
    {
        return [
            'meanDecisionGap' => $profile->meanDecisionGap,
            'progressivePassShare' => $profile->progressivePassShare,
            'chancesPer90' => $profile->chancesPer90,
            'goalsPer90' => $profile->goalsPer90,
            'chancesConcededPer90' => $profile->chancesConcededPer90,
            'goalsConcededPer90' => $profile->goalsConcededPer90,
        ];
    }
}
