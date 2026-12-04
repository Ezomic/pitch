<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Actions\Season\SeasonReview;
use App\Actions\Season\Standings;
use App\Models\Fixture;
use App\Models\Season;
use App\Models\Squad;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;

/** The props of the season page: table, fixtures, objective and history. */
class SeasonPresenter
{
    public function __construct(
        private readonly Standings $standings,
        private readonly SeasonReview $seasonReview = new SeasonReview,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function show(User $user, Season $season): array
    {
        $season->load(['fixtures' => fn ($query) => $query->where('youth', false)]);
        /** @var Collection<int, Team> $teams */
        $teams = Team::all()->keyBy('id');

        $nextUnplayed = $season->fixtures->firstWhere('played', false);
        $current = $nextUnplayed?->matchday;
        $due = $season->dueUserFixture();

        $table = $this->standings->handle($season);

        $objective = $this->objective($table, $current === null);

        return [
            'seasonNumber' => $season->number,
            'division' => $season->division,
            'promotes' => $season->division > Squad::TOP_DIVISION,
            'relegates' => $season->division < Squad::BOTTOM_DIVISION,
            'history' => $this->history($user),
            'preseason' => $this->preseason($season, $teams),
            'objective' => $objective,
            // How the campaign went, once there is a campaign to look back on.
            'review' => $current === null ? $this->seasonReview->handle($season, $table, $objective) : null,
            'standings' => $table,
            'matchdays' => $this->matchdays($season, $teams),
            'currentMatchday' => $current,
            'currentDate' => $season->current_date->toDateString(),
            'nextFixtureDate' => $nextUnplayed?->scheduled_on?->toDateString(),
            'nextFixture' => $this->nextFixture($season, $teams, $current),
            'liveFixture' => $due === null ? null : [
                'opponentName' => $this->sideName($due->userIsHome() ? $due->away_team_id : $due->home_team_id, $teams),
                'home' => $due->userIsHome(),
                // The league match is played out in the positional engine at /play,
                // the same engine and screen a friendly uses.
                'url' => route('play.show'),
                'scoutUrl' => route('season.scout', $due),
            ],
            'complete' => $current === null,
        ];
    }

    /**
     * The preseason friendlies and whether any are still to be played.
     *
     * @param  Collection<int, Team>  $teams
     * @return array{pending: bool, matches: list<array<string, mixed>>}
     */
    private function preseason(Season $season, Collection $teams): array
    {
        $friendlies = $season->friendlies()->get();

        $matches = [];
        foreach ($friendlies as $friendly) {
            $opponent = $teams->get($friendly->opponent_team_id);

            $matches[] = [
                'opponentName' => $opponent instanceof Team ? $opponent->name : 'Rival',
                'home' => $friendly->home,
                'played' => $friendly->played,
                'userGoals' => $friendly->user_goals,
                'opponentGoals' => $friendly->opponent_goals,
            ];
        }

        return [
            'pending' => $friendlies->contains(fn ($f) => ! $f->played),
            'matches' => $matches,
        ];
    }

    /**
     * The board's expectation for the campaign: a top-half finish. Returns the
     * target position, the user's current standing, and (once the season is done)
     * whether it was met.
     *
     * @param  list<array<string, mixed>>  $table
     * @return array{target: int, position: int, teams: int, met: bool|null}
     */
    private function objective(array $table, bool $complete): array
    {
        $teams = count($table);
        $target = max(1, intdiv($teams, 2));

        $position = $teams;
        foreach ($table as $index => $row) {
            if ($row['isUser'] === true) {
                $position = $index + 1;
                break;
            }
        }

        return [
            'target' => $target,
            'position' => $position,
            'teams' => $teams,
            'met' => $complete ? $position <= $target : null,
        ];
    }

    /**
     * @return list<array{number: int, position: int, points: int, teams: int}>
     */
    private function history(User $user): array
    {
        $history = [];

        foreach ($user->seasons()->whereNotNull('completed_at')->orderByDesc('number')->get() as $season) {
            $table = $this->standings->handle($season);
            $position = 0;
            foreach ($table as $index => $row) {
                if ($row['isUser'] === true) {
                    $position = $index + 1;
                    break;
                }
            }

            $userRow = collect($table)->firstWhere('isUser', true);

            $history[] = [
                'number' => $season->number,
                'position' => $position,
                'points' => is_array($userRow) ? (int) $userRow['points'] : 0,
                'teams' => count($table),
            ];
        }

        return $history;
    }

    /**
     * @param  Collection<int, Team>  $teams
     * @return list<array<string, mixed>>
     */
    private function matchdays(Season $season, Collection $teams): array
    {
        $grouped = [];

        foreach ($season->fixtures->groupBy('matchday') as $matchday => $fixtures) {
            $grouped[] = [
                'matchday' => (int) $matchday,
                'fixtures' => $fixtures->map(fn (Fixture $fixture) => [
                    'id' => $fixture->id,
                    'homeName' => $this->sideName($fixture->home_team_id, $teams),
                    'awayName' => $this->sideName($fixture->away_team_id, $teams),
                    'homeGoals' => $fixture->home_goals,
                    'awayGoals' => $fixture->away_goals,
                    'played' => $fixture->played,
                    'isUser' => $fixture->involvesUser(),
                    'isDerby' => $fixture->involvesUser()
                        && (bool) $teams->get($fixture->home_team_id ?? $fixture->away_team_id)->is_derby,
                    'reportUrl' => $fixture->involvesUser() && $fixture->played
                        ? route('season.report', $fixture)
                        : null,
                ])->all(),
            ];
        }

        return $grouped;
    }

    /**
     * @param  Collection<int, Team>  $teams
     * @return array<string, mixed>|null
     */
    private function nextFixture(Season $season, Collection $teams, ?int $current): ?array
    {
        if ($current === null) {
            return null;
        }

        $fixture = $season->fixtures
            ->where('matchday', $current)
            ->first(fn (Fixture $f) => $f->involvesUser());

        if ($fixture === null) {
            return null;
        }

        $opponentId = $fixture->userIsHome() ? $fixture->away_team_id : $fixture->home_team_id;

        return [
            'opponentName' => $this->sideName($opponentId, $teams),
            'home' => $fixture->userIsHome(),
        ];
    }

    /**
     * @param  Collection<int, Team>  $teams
     */
    private function sideName(?int $teamId, Collection $teams): string
    {
        if ($teamId === null) {
            return 'Your squad';
        }

        return $teams->get($teamId)->name;
    }
}
