<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Actions\League\LeagueFeed;
use App\Actions\League\LeagueTable;
use App\Models\Career;
use App\Models\CareerInvitation;
use App\Models\CareerMembership;
use App\Models\Fixture;
use App\Models\LeagueRound;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Sim\Engine\Formation;
use App\Sim\Engine\Mentality;
use Illuminate\Support\Collection;

/** The props of the league lobby: who is in, which club they run, and what is still free. */
class LeaguePresenter
{
    public function __construct(
        private readonly LeagueTable $table,
        private readonly LeagueFeed $feed,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function lobby(Career $career, User $user, CareerMembership $seat, ?LeagueRound $round, Season $season): array
    {
        $memberships = $career->memberships()->with(['user', 'team'])->orderBy('id')->get();
        $taken = $memberships->pluck('team_id')->filter()->all();

        return [
            'table' => $this->table->handle($career, $season),
            'feed' => $this->feed->handle($career, $season),
            'round' => $round instanceof LeagueRound ? $this->round($round, $seat, $memberships) : null,
            'previousRounds' => $career->rounds()
                ->when($round instanceof LeagueRound, fn ($query) => $query->whereKeyNot($round?->id))
                ->reorder('matchday', 'desc')->limit(3)->get()
                ->map(fn (LeagueRound $r): array => ['matchday' => $r->matchday, 'status' => $r->status])
                ->all(),
            'formations' => array_values(array_map(
                fn (Formation $f): array => ['id' => $f->id, 'name' => $f->name],
                Formation::all(),
            )),
            'mentalities' => array_map(
                fn (Mentality $m): array => ['id' => $m->value, 'name' => ucfirst($m->value)],
                Mentality::cases(),
            ),
            'career' => ['id' => $career->id, 'name' => $career->name, 'roundHours' => $career->round_hours],
            'isOwner' => $seat->isOwner(),
            'yourTeamId' => $seat->team_id,
            'members' => $memberships->map(fn (CareerMembership $m): array => [
                'id' => $m->id,
                'name' => $m->user->name,
                'club' => $m->team?->name,
                'owner' => $m->isOwner(),
                'you' => $m->user_id === $user->id,
            ])->all(),
            // Everything nobody has claimed is run by the AI until somebody does.
            'availableClubs' => Team::query()->where('is_youth', false)
                ->whereNotIn('id', $taken)->orderBy('name')
                ->get()->map(fn (Team $t): array => [
                    'id' => $t->id, 'name' => $t->name, 'division' => $t->division,
                ])->all(),
            'invitations' => $seat->isOwner()
                ? $career->invitations()->latest('id')->get()->map(fn (CareerInvitation $i): array => [
                    'id' => $i->id,
                    'url' => route('league.join', $i->token),
                    'status' => $i->status(),
                    'expiresAt' => $i->expires_at?->toDateString(),
                ])->all()
                : [],
        ];
    }

    /**
     * @param  Collection<int, CareerMembership>  $memberships
     * @return array<string, mixed>
     */
    private function round(LeagueRound $round, CareerMembership $seat, Collection $memberships): array
    {
        $orders = $round->orders()->get()->keyBy('career_membership_id');
        $mine = $orders->get($seat->id);
        $names = $memberships->pluck('team.name', 'team_id');

        return [
            'matchday' => $round->matchday,
            'status' => $round->status,
            'deadlineAt' => $round->deadline_at?->toIso8601String(),
            'waitingOn' => $memberships->whereNotNull('team_id')
                ->filter(fn (CareerMembership $m): bool => $orders->get($m->id)?->ready !== true)
                ->pluck('user.name')->values()->all(),
            'yourOrder' => $mine === null ? null : [
                'formation' => $mine->formation,
                'mentality' => $mine->mentality,
                'ready' => $mine->ready,
            ],
            'fixtures' => $round->season->fixtures()->withoutRunnerLog()
                ->where('youth', false)->where('matchday', $round->matchday)
                ->with(['homeTeam', 'awayTeam'])->get()
                ->map(fn (Fixture $f): array => [
                    'id' => $f->id,
                    'home' => $f->homeTeam?->name,
                    'away' => $f->awayTeam?->name,
                    'homeGoals' => $f->home_goals,
                    'awayGoals' => $f->away_goals,
                    'played' => $f->played,
                    'hasReplay' => $round->status === LeagueRound::RESOLVED && $f->hasStoredReplay(),
                    // A duel is the fixture two managers both have a stake in.
                    'duel' => $names->has($f->home_team_id) && $names->has($f->away_team_id),
                    'yours' => $seat->team_id !== null
                        && ($f->home_team_id === $seat->team_id || $f->away_team_id === $seat->team_id),
                ])->all(),
        ];
    }
}
