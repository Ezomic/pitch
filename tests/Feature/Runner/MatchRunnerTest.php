<?php

declare(strict_types=1);

use App\Models\Team;
use App\Sim\Runner\CliMatchRunner;
use App\Sim\Runner\MatchRunner;
use App\Sim\Runner\MatchRunnerException;
use App\Sim\Runner\RunnerInput;
use App\Sim\Runner\RunnerResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\Support\FakeMatchRunner;
use Tests\Support\JsonSchema;

uses(RefreshDatabase::class);

// Copied from Ezomic/nutmeg at d23ecb5 (runner/schema and runner/tests/data). Refresh them together when the contract changes.
const NUTMEG_FIXTURES = __DIR__.'/../../Fixtures/runner/nutmeg';

function runnerInput(): RunnerInput
{
    $home = Team::factory()->create(['name' => 'Harbour FC', 'formation' => '442', 'mentality' => 'attacking', 'keeping' => 71])->fresh();
    $away = Team::factory()->create(['name' => 'Mill Town', 'formation' => '532', 'mentality' => 'defensive'])->fresh();

    return new RunnerInput($home->setup(), $away->setup(), 4242, $home->name, $away->name);
}

it('sends the match in the shape of the runner contract', function () {
    $payload = runnerInput()->toArray();
    $home = $payload['home'];
    $keepers = collect($home['lineup'])->where('position', 'GK');
    $ids = collect([...$home['lineup'], ...$payload['away']['lineup']])->pluck('id');

    expect($payload['schemaVersion'])->toBe(1)
        ->and($payload['engineVersion'])->toBe('0.1.0')
        ->and($payload['seed'])->toBe(4242)
        ->and($payload['context'])->toBe(['homeAdvantage' => 1.06])
        ->and($home['name'])->toBe('Harbour FC')
        ->and($home['formation'])->toBe('442')
        ->and($home['mentality'])->toBe('attacking')
        ->and($payload['away']['name'])->toBe('Mill Town')
        ->and($payload['away']['formation'])->toBe('532')
        ->and($payload['away']['mentality'])->toBe('defensive')
        ->and($home['lineup'])->toHaveCount(11)
        ->and($keepers)->toHaveCount(1)
        ->and($keepers->first()['slot'])->toBe(0)
        ->and($keepers->first()['attributes']['handling'])->toBe(71)
        ->and($ids->unique())->toHaveCount(22)
        ->and($ids->min())->toBe(1);
});

it('sends input that conforms to the runner input schema', function () {
    $schema = new JsonSchema(NUTMEG_FIXTURES.'/match-input.schema.json');

    expect($schema->errors(runnerInput()->toArray()))->toBe([])
        ->and($schema->errors(['schema' => 1, 'seed' => 1, 'home' => [], 'away' => []]))->not->toBe([]);
});

it('reads the result nutmeg-run produces', function () {
    /** @var array<mixed> $data */
    $data = json_decode((string) file_get_contents(NUTMEG_FIXTURES.'/expected_result.json'), true, flags: JSON_THROW_ON_ERROR);

    $result = RunnerResult::fromArray($data);

    expect($result->version)->toBe('0.1.0')
        ->and($result->homeGoals)->toBe(0)
        ->and($result->awayGoals)->toBe(2)
        ->and($result->stats['possession'])->toBe([56.3, 43.7])
        ->and($result->stats['shots'][0])->toBe(8)
        ->and($result->events)->toHaveCount(82);
});

it('keeps the hand-written runner results valid against the result schema', function (string $golden) {
    $schema = new JsonSchema(NUTMEG_FIXTURES.'/match-result.schema.json');

    expect($schema->errors(json_decode((string) file_get_contents(__DIR__."/../../Fixtures/runner/{$golden}.json"))))->toBe([]);
})->with(['win', 'draw']);

it('reads a golden runner result', function () {
    $result = FakeMatchRunner::golden('win');

    expect($result->version)->toBe('0.1.0')
        ->and($result->homeGoals)->toBe(2)
        ->and($result->awayGoals)->toBe(1)
        ->and($result->stats['shots'])->toBe([11, 7])
        ->and($result->events)->toHaveCount(3);
});

it('rejects a result that does not match the schema', function (array $data) {
    RunnerResult::fromArray($data);
})->throws(MatchRunnerException::class, 'does not match the schema')->with([
    'the old shape' => [['version' => 'v', 'home_goals' => 1, 'away_goals' => 0, 'stats' => [], 'events' => []]],
    'no version' => [['score' => ['home' => 1, 'away' => 0], 'teams' => ['home' => [], 'away' => []], 'events' => []]],
    'empty version' => [['engineVersion' => '', 'score' => ['home' => 1, 'away' => 0], 'teams' => ['home' => [], 'away' => []], 'events' => []]],
    'goals not an int' => [['engineVersion' => 'v', 'score' => ['home' => '1', 'away' => 0], 'teams' => ['home' => [], 'away' => []], 'events' => []]],
    'negative goals' => [['engineVersion' => 'v', 'score' => ['home' => 1, 'away' => -1], 'teams' => ['home' => [], 'away' => []], 'events' => []]],
    'missing away goals' => [['engineVersion' => 'v', 'score' => ['home' => 1], 'teams' => ['home' => [], 'away' => []], 'events' => []]],
    'no team stats' => [['engineVersion' => 'v', 'score' => ['home' => 1, 'away' => 0], 'teams' => ['home' => []], 'events' => []]],
    'events not a list' => [['engineVersion' => 'v', 'score' => ['home' => 1, 'away' => 0], 'teams' => ['home' => [], 'away' => []], 'events' => 'x']],
]);

it('runs the binary on a match file and reads the result from stdout', function () {
    $sent = null;
    Process::fake(['*' => function (PendingProcess $process) use (&$sent) {
        $sent = json_decode((string) file_get_contents($process->command[1]), true);

        return Process::result((string) file_get_contents(__DIR__.'/../../Fixtures/runner/win.json'));
    }]);

    $result = (new CliMatchRunner('/opt/nutmeg/runner'))->run(runnerInput());

    expect($result->homeGoals)->toBe(2)
        ->and($sent['schemaVersion'])->toBe(1)
        ->and($sent['seed'])->toBe(4242);

    Process::assertRan(fn (PendingProcess $process): bool => count($process->command) === 2
        && $process->command[0] === '/opt/nutmeg/runner'
        && $process->input === null
        && ! file_exists($process->command[1]));
});

it('fails when the runner exits non-zero', function () {
    Process::fake(['*' => Process::result('', 'segfault', 139)]);

    (new CliMatchRunner('/opt/nutmeg/runner'))->run(runnerInput());
})->throws(MatchRunnerException::class, 'exited with code 139: segfault');

it('fails when the runner prints something that is not JSON', function () {
    Process::fake(['*' => Process::result('not json')]);

    (new CliMatchRunner('/opt/nutmeg/runner'))->run(runnerInput());
})->throws(MatchRunnerException::class, 'did not return JSON');

it('fails when the runner prints JSON that is not an object', function () {
    Process::fake(['*' => Process::result('5')]);

    (new CliMatchRunner('/opt/nutmeg/runner'))->run(runnerInput());
})->throws(MatchRunnerException::class, 'did not return a JSON object');

it('fails when no binary is configured', function (?string $binary) {
    (new CliMatchRunner($binary))->run(runnerInput());
})->throws(MatchRunnerException::class, 'No match runner binary')->with([null, '']);

it('binds the CLI runner from config', function () {
    config(['pitch.runner.binary' => '/opt/nutmeg/runner']);

    expect(app(MatchRunner::class))->toBeInstanceOf(CliMatchRunner::class);
});

it('runs a match through the real binary', function () {
    $result = app(MatchRunner::class)->run(runnerInput());

    expect($result->version)->toBe(RunnerInput::ENGINE_VERSION)
        ->and($result->homeGoals)->toBeGreaterThanOrEqual(0);
})->skip(
    fn (): bool => ! is_string(env('PITCH_RUNNER_BINARY')) || ! is_executable((string) env('PITCH_RUNNER_BINARY')),
    'The Nutmeg runner binary is not installed (set PITCH_RUNNER_BINARY).',
);
