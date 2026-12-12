<?php

declare(strict_types=1);

namespace App\Sim\Runner;

use App\Sim\Domain\Attributes;
use App\Sim\Domain\Position;
use App\Sim\Squad\TeamSetup;

final readonly class RunnerInput
{
    public const int SCHEMA_VERSION = 1;

    public const string ENGINE_VERSION = '0.1.0';

    public const float HOME_ADVANTAGE = 1.06;

    private const int PLAYERS_PER_SIDE = 11;

    /** Pitch models no outfield skills for a keeper, so he gets the runner's neutral default. */
    private const int KEEPER_OUTFIELD = 50;

    public function __construct(
        public TeamSetup $home,
        public TeamSetup $away,
        public int $seed,
        public string $homeName,
        public string $awayName,
    ) {}

    /**
     * The match in the shape of Nutmeg's runner/schema/match-input.schema.json.
     *
     * @return array{schemaVersion: int, engineVersion: string, seed: int, context: array{homeAdvantage: float}, home: array<string, mixed>, away: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'engineVersion' => self::ENGINE_VERSION,
            'seed' => $this->seed,
            'context' => ['homeAdvantage' => self::HOME_ADVANTAGE],
            'home' => self::side($this->home, $this->homeName, 0),
            'away' => self::side($this->away, $this->awayName, self::PLAYERS_PER_SIDE),
        ];
    }

    /**
     * Player ids only need to be unique within the match, so each side numbers
     * its eleven from an offset: the keeper first, then the outfielders by slot.
     *
     * @return array<string, mixed>
     */
    private static function side(TeamSetup $setup, string $name, int $idOffset): array
    {
        $keeper = new Attributes(...array_fill(0, 6, self::KEEPER_OUTFIELD));
        $lineup = [self::player($idOffset + 1, $name, Position::Goalkeeper, 0, $keeper, ['handling' => max(1, min(100, $setup->goalkeeping))])];

        foreach ($setup->bySlot as $slot => $attributes) {
            $lineup[] = self::player($idOffset + count($lineup) + 1, $name, $setup->formation->layout[$slot][1], $slot, $attributes);
        }

        return [
            'name' => $name,
            'formation' => $setup->formation->id,
            'mentality' => $setup->mentality->value,
            'lineup' => $lineup,
        ];
    }

    /**
     * @param  array<string, int>  $extras
     * @return array<string, mixed>
     */
    private static function player(int $id, string $team, Position $position, int $slot, Attributes $attributes, array $extras = []): array
    {
        return [
            'id' => $id,
            'name' => $team.' '.$slot,
            'position' => $position->value,
            'slot' => $slot,
            'attributes' => [
                'vision' => $attributes->vision,
                'passing' => $attributes->passing,
                'dribbling' => $attributes->dribbling,
                'finishing' => $attributes->finishing,
                'tackling' => $attributes->tackling,
                'pace' => $attributes->pace,
                ...$extras,
            ],
        ];
    }
}
