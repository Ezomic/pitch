<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Actions\Season\RateClubs;
use App\Models\LiveMatch;
use App\Models\Player;
use App\Models\Squad;
use App\Models\User;
use App\Sim\Analysis\MatchRatings;
use App\Sim\Analysis\MatchSummary;
use App\Sim\Engine\Formation;
use App\Sim\Pitch\PitchState;
use App\Sim\Pitch\PositionalEngine;

/** The props of the live match screen, for a match in play or one being replayed. */
class LiveSimPresenter
{
    public function __construct(
        private readonly RateClubs $rateClubs = new RateClubs,
    ) {}

    /**
     * @param  array{frames: list<array<string, mixed>>, homeGoals: int, awayGoals: int}|null  $replay
     * @return array<string, mixed>
     */
    public function page(User $user, Squad $squad, LiveMatch $match, ?array $replay): array
    {
        $lineupIds = array_map('intval', array_values($squad->assignments()->pluck('player_id', 'slot')->all()));

        // Drawn from the same pool the lineup was picked from. Filtering on
        // user_id alone left the bench empty for a default squad, whose players
        // are unowned pool players, so no substitution could ever be made.
        $bench = Player::query()->selectableFor($user->currentCareerId())->whereNotIn('id', $lineupIds)
            ->orderBy('position')->orderBy('name')->get()
            ->map(fn (Player $player) => [
                'id' => $player->id,
                'name' => $player->name,
                'position' => $player->position->value,
                'fitness' => $player->fitness,
            ])->values()->all();

        $onPitch = [];
        foreach ($squad->assignments()->with('player')->get() as $assignment) {
            $onPitch[] = ['slot' => (int) $assignment->slot, 'name' => $assignment->player->name];
        }

        // How the two sides rate in the division they share, so the size of the
        // task is clear before kick-off.
        $rated = $this->rateClubs->handle($squad);

        return [
            'matchId' => $match->id,
            'players' => $match->players,
            'homeName' => $match->home_name,
            'awayName' => $match->away_name,
            'homeStars' => $rated[RateClubs::USER_KEY]['league'] ?? null,
            'awayStars' => $match->opponent_team_id !== null
                ? ($rated[$match->opponent_team_id]['league'] ?? null)
                : null,
            'totalTicks' => $match->total_ticks,
            'subsRemaining' => $match->subs_remaining,
            'onPitch' => $onPitch,
            'bench' => $bench,
            // Where the match already is. A resumed match picks up from its
            // current tick with the score and feed it had built up: the frames
            // it already played are not persisted, so the action so far is read
            // in the feed rather than re-watched.
            'currentTick' => $match->current_tick,
            // Held at the whistle: the first half is over and the second has not
            // started, which is the manager's moment to change things.
            'atInterval' => $match->status === LiveMatch::LIVE
                && $match->current_tick === PositionalEngine::HALF_TICK
                && ! ($match->pitch_state['secondHalf'] ?? false),
            'halfTick' => PositionalEngine::HALF_TICK,
            'energy' => $this->energy($match),
            'hurt' => $replay === null ? PitchState::fromSnapshot($match->pitch_state)->hurt(0) : [],
            'homeGoals' => $match->home_goals,
            'awayGoals' => $match->away_goals,
            'moments' => $match->moments,
            'mentality' => $match->pitch_state['homeMentality'] ?? 'balanced',
            'formation' => $this->currentFormation($match, $squad),
            'formations' => array_map(
                fn (Formation $f): array => ['id' => $f->id, 'name' => $f->name],
                array_values(Formation::all()),
            ),
            // A league match counts: the score is written onto the fixture at
            // full time. A friendly does not.
            'competitive' => $match->fixture_id !== null,
            'seasonUrl' => route('season.show'),
            // A finished match can be watched again from its seed. The whole
            // re-simulation is handed over at once, so the page plays it back
            // rather than asking the server for the next slice.
            'replay' => $replay,
            'replayUrl' => $match->status === LiveMatch::FINISHED ? route('play.replay', $match) : null,
            // What the match produced, tallied as it was played. Null until there
            // is something to show.
            'summary' => $match->summary !== null ? MatchSummary::forDisplay($match->summary) : null,
            // How everyone did, read off what they contributed.
            'ratings' => $match->summary !== null ? $this->ratings($match) : null,
        ];
    }

    /**
     * What is left in each of the manager's outfielders' legs, by slot, so a
     * match picked up mid-way shows who is tired.
     *
     * @return array<int, int>
     */
    private function energy(LiveMatch $match): array
    {
        $energy = [];
        foreach ($match->pitch_state['players'] ?? [] as $player) {
            if ((int) $player['side'] === 0 && (int) $player['slot'] !== 0) {
                $energy[(int) $player['slot']] = (int) round(((float) ($player['st'] ?? 1.0)) * 100);
            }
        }

        return $energy;
    }

    /**
     * The manager's own players, rated, best first. The opposition is unnamed,
     * so rating them would say nothing.
     *
     * @return list<array{name: string, rating: float, motm: bool}>
     */
    private function ratings(LiveMatch $match): array
    {
        $names = [];
        foreach ($match->players as $player) {
            if ((int) $player['s'] === 0 && ($player['pid'] ?? null) !== null) {
                $names[(int) $player['pid']] = $player['name'] ?? 'Unknown';
            }
        }

        $ratings = new MatchRatings;
        $best = $ratings->playerOfTheMatch($match->summary ?? [], fn ($who): bool => isset($names[$who]));

        $rows = [];
        foreach ($ratings->forMatch($match->summary ?? []) as $who => $rating) {
            if (! isset($names[$who])) {
                continue;
            }

            $rows[] = ['name' => $names[$who], 'rating' => $rating, 'motm' => $best !== null && $best['who'] === $who];
        }

        usort($rows, fn (array $a, array $b): int => $b['rating'] <=> $a['rating']);

        return $rows;
    }

    /**
     * The shape the side is in: whatever it was last changed to during the
     * match, or the one the squad started in.
     */
    private function currentFormation(LiveMatch $match, Squad $squad): string
    {
        foreach (array_reverse($match->interventions ?? []) as $intervention) {
            if (($intervention['type'] ?? null) === 'formation') {
                return (string) $intervention['value'];
            }
        }

        return $squad->setup()->formation->id;
    }
}
