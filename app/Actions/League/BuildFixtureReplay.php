<?php

declare(strict_types=1);

namespace App\Actions\League;

use App\Models\Fixture;
use Illuminate\Support\Str;

class BuildFixtureReplay
{
    /**
     * What the replay page shows, read only from the log the runner stored with
     * the fixture. The scoreline is counted from the goal events, so it is the
     * log's own account of the match and not a copy of the fixture's columns.
     *
     * @return array{
     *     home: string|null,
     *     away: string|null,
     *     matchday: int,
     *     version: string|null,
     *     homeGoals: int,
     *     awayGoals: int,
     *     stats: list<array{label: string, home: int|float, away: int|float}>,
     *     moments: list<array{minute: int, kind: string, text: string}>
     * }
     */
    public function handle(Fixture $fixture): array
    {
        $home = $fixture->homeTeam?->name;
        $away = $fixture->awayTeam?->name;

        $goals = collect($fixture->runner_events ?? [])
            ->filter(fn (array $event): bool => ($event['type'] ?? null) === 'goal' && in_array($event['team'] ?? null, ['home', 'away'], true))
            ->sortBy(fn (array $event): int => (int) ($event['minute'] ?? 0))
            ->values();

        return [
            'home' => $home,
            'away' => $away,
            'matchday' => $fixture->matchday,
            'version' => $fixture->runner_version,
            'homeGoals' => $goals->where('team', 'home')->count(),
            'awayGoals' => $goals->where('team', 'away')->count(),
            'stats' => $this->stats($fixture->runner_result['stats'] ?? []),
            'moments' => array_values($goals->map(fn (array $event): array => [
                'minute' => (int) ($event['minute'] ?? 0),
                'kind' => 'goal',
                'text' => 'Goal for '.($event['team'] === 'home' ? $home : $away),
            ])->all()),
        ];
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return list<array{label: string, home: int|float, away: int|float}>
     */
    private function stats(array $stats): array
    {
        $rows = [];
        foreach ($stats as $name => $pair) {
            if (is_array($pair) && count($pair) === 2 && is_numeric($pair[0] ?? null) && is_numeric($pair[1] ?? null)) {
                $rows[] = [
                    'label' => Str::headline((string) $name),
                    'home' => $pair[0] + 0,
                    'away' => $pair[1] + 0,
                ];
            }
        }

        return $rows;
    }
}
