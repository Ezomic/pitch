<?php

declare(strict_types=1);

namespace App\Sim\Runner;

final readonly class RunnerResult
{
    /**
     * @param  array<string, array{int|float, int|float}>  $stats  counter => [home, away]
     * @param  list<array<string, mixed>>  $events
     */
    public function __construct(
        public string $version,
        public int $homeGoals,
        public int $awayGoals,
        public array $stats,
        public array $events,
    ) {}

    /**
     * Read a result in the shape of Nutmeg's runner/schema/match-result.schema.json.
     *
     * @param  array<mixed>  $data
     *
     * @throws MatchRunnerException
     */
    public static function fromArray(array $data): self
    {
        $version = $data['engineVersion'] ?? null;
        $score = $data['score'] ?? null;
        $teams = $data['teams'] ?? null;
        $events = $data['events'] ?? null;

        if (! is_string($version) || $version === ''
            || ! is_array($score) || ! self::goals($score['home'] ?? null) || ! self::goals($score['away'] ?? null)
            || ! is_array($teams) || ! is_array($teams['home'] ?? null) || ! is_array($teams['away'] ?? null)
            || ! is_array($events) || ! array_is_list($events)) {
            throw new MatchRunnerException('The runner returned a result that does not match the schema.');
        }

        /** @var list<array<string, mixed>> $events */
        return new self($version, $score['home'], $score['away'], self::stats($teams['home'], $teams['away']), $events);
    }

    /** @phpstan-assert-if-true int<0, max> $value */
    private static function goals(mixed $value): bool
    {
        return is_int($value) && $value >= 0;
    }

    /**
     * @param  array<mixed>  $home
     * @param  array<mixed>  $away
     * @return array<string, array{int|float, int|float}>
     */
    private static function stats(array $home, array $away): array
    {
        $stats = [];
        foreach ($home as $name => $value) {
            $other = $away[$name] ?? null;
            if (is_string($name) && (is_int($value) || is_float($value)) && (is_int($other) || is_float($other))) {
                $stats[$name] = [$value, $other];
            }
        }

        return $stats;
    }
}
