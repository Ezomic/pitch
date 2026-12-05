<?php

declare(strict_types=1);

use App\Actions\Career\CreateCareer;
use App\Actions\League\EnsureLeagueSeason;
use App\Models\Career;
use App\Models\CareerMembership;
use App\Models\Player;
use App\Models\Scout;
use App\Models\Team;
use App\Models\User;
use App\Sim\Domain\Position;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Team::factory()->count(6)->create(['is_youth' => false]);
    Player::factory()->count(4)->create(['position' => Position::Defender]);
    Player::factory()->count(5)->create(['position' => Position::Midfielder]);
    Player::factory()->count(4)->create(['position' => Position::Forward]);
});

it('keeps a manager out of another manager\'s save', function (string $method, string $route) {
    $owner = User::factory()->create();
    $career = $owner->currentCareer();

    $this->actingAs(User::factory()->create())
        ->{$method}(route($route, $career), ['name' => 'Mine now'])
        ->assertForbidden();

    expect($career->fresh()?->name)->not->toBe('Mine now');
})->with([
    'switch' => ['post', 'careers.switch'],
    'rename' => ['patch', 'careers.rename'],
    'destroy' => ['delete', 'careers.destroy'],
]);

it('keeps a stranger out of a league, and hides a solo save behind the league routes', function (string $method, string $route) {
    $owner = User::factory()->create();
    $solo = app(CreateCareer::class)->handle($owner, 'Solo save');
    $league = app(CreateCareer::class)->handle($owner, 'Sunday League', Career::LEAGUE);
    $team = Team::query()->firstOrFail();
    $seat = $league->seatFor($owner);
    $params = fn (Career $career): array => match ($route) {
        'league.claim' => [$career, $team],
        'league.remove' => [$career, $seat],
        default => [$career],
    };
    $body = ['formation' => '442', 'mentality' => 'balanced', 'ready' => true, 'hours' => 6];

    $this->actingAs(User::factory()->create())
        ->{$method}(route($route, $params($league)), $body)
        ->assertForbidden();

    $this->actingAs($owner)
        ->{$method}(route($route, $params($solo)), $body)
        ->assertNotFound();
})->with([
    'show' => ['get', 'league.show'],
    'invite' => ['post', 'league.invite'],
    'claim' => ['post', 'league.claim'],
    'release' => ['delete', 'league.release'],
    'remove' => ['delete', 'league.remove'],
    'order' => ['post', 'league.order'],
    'cadence' => ['post', 'league.cadence'],
]);

it('keeps the league\'s running to its owner', function (string $method, string $route) {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $league = app(CreateCareer::class)->handle($owner, 'Sunday League', Career::LEAGUE);
    $league->memberships()->create(['user_id' => $member->id, 'role' => CareerMembership::MEMBER]);
    $params = $route === 'league.remove' ? [$league, $league->seatFor($owner)] : [$league];

    $this->actingAs($member)->{$method}(route($route, $params), ['hours' => 6])->assertForbidden();

    expect($league->invitations()->count())->toBe(0)
        ->and($league->fresh()?->round_hours)->toBe(Career::DEFAULT_ROUND_HOURS)
        ->and($league->seatFor($owner))->not->toBeNull();
})->with([
    'invite' => ['post', 'league.invite'],
    'remove' => ['delete', 'league.remove'],
    'cadence' => ['post', 'league.cadence'],
]);

it('keeps a stranger out of a league replay', function () {
    $owner = User::factory()->create();
    $league = app(CreateCareer::class)->handle($owner, 'Sunday League', Career::LEAGUE);
    $fixture = app(EnsureLeagueSeason::class)->handle($league)->fixtures()->firstOrFail();

    $this->actingAs(User::factory()->create())
        ->get(route('league.replay', [$league, $fixture]))
        ->assertForbidden();
});

it('keeps a manager out of another manager\'s live match', function (string $method, string $route, array $body) {
    $owner = User::factory()->create();
    $matchId = $this->actingAs($owner)->get(route('play.show'))->viewData('page')['props']['matchId'];

    $this->actingAs(User::factory()->create())
        ->{$method}(route($route, $matchId), $body)
        ->assertForbidden();
})->with([
    'replay' => ['get', 'play.replay', []],
    'advance' => ['postJson', 'play.advance', ['ticks' => 30]],
    'sub' => ['postJson', 'play.sub', ['out_slot' => 1, 'player_id' => 1]],
    'mentality' => ['postJson', 'play.mentality', ['mentality' => 'attacking']],
    'formation' => ['postJson', 'play.formation', ['formation' => '442']],
]);

it('reports another club\'s scout as missing', function (string $route) {
    $scout = Scout::factory()->for(User::factory()->create())->idle()->create();

    $this->actingAs(User::factory()->create())->post(route($route, $scout))->assertNotFound();
})->with(['scouts.hire', 'scouts.assign', 'scouts.recall']);

it('reports another club\'s player as missing', function (string $method, string $route, bool $youth) {
    $rival = User::factory()->create();
    $player = $youth
        ? Player::factory()->youth($rival->id)->create(['age' => 18])
        : Player::factory()->create(['user_id' => $rival->id, 'career_id' => $rival->currentCareerId()]);

    $this->actingAs(User::factory()->create())
        ->{$method}(route($route, $player), ['focus' => 'pace'])
        ->assertNotFound();

    expect($player->fresh()?->training_focus)->toBeNull();
})->with([
    'senior training focus' => ['patch', 'training.focus', false],
    'promote' => ['post', 'youth.promote', true],
    'loan' => ['post', 'youth.loan', true],
    'recall' => ['post', 'youth.recall', true],
    'youth training focus' => ['patch', 'youth.focus', true],
]);

it('still lets a manager act on their own players and scouts', function () {
    $user = User::factory()->create();
    $senior = Player::factory()->create(['user_id' => $user->id, 'career_id' => $user->currentCareerId()]);
    $youth = Player::factory()->youth($user->id)->create();
    $scout = Scout::factory()->for($user)->scouting()->create();

    $this->actingAs($user)->patch(route('training.focus', $senior), ['focus' => 'pace'])->assertRedirect(route('training.index'));
    $this->actingAs($user)->patch(route('youth.focus', $youth), ['focus' => 'pace'])->assertRedirect(route('youth.index'));
    $this->actingAs($user)->post(route('scouts.recall', $scout))->assertRedirect(route('scouts.index'));

    expect($senior->fresh()?->training_focus)->toBe('pace')
        ->and($youth->fresh()?->training_focus)->toBe('pace');
});
