<?php

declare(strict_types=1);

use App\Actions\Career\ClaimClub;
use App\Actions\Career\CreateCareer;
use App\Actions\League\CurrentRound;
use App\Actions\League\EnsureLeagueSeason;
use App\Actions\League\ResolveRound;
use App\Actions\League\SubmitOrder;
use App\Actions\Season\EnsureSeason;
use App\Models\Career;
use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Team::factory()->count(4)->create(['is_youth' => false]);
});

/** @return array{Career, User} */
function ownedLeague(): array
{
    $owner = User::factory()->create();
    $career = app(CreateCareer::class)->handle($owner, 'Sunday League', Career::LEAGUE);
    $club = Team::query()->where('is_youth', false)->orderBy('id')->firstOrFail();
    app(ClaimClub::class)->handle($career->seatFor($owner), $club);

    return [$career, $owner];
}

it('sends the league owner to the lobby instead of the solo game', function (string $method, string $route) {
    [$career, $owner] = ownedLeague();

    $this->actingAs($owner)
        ->{$method}(route($route))
        ->assertRedirect(route('league.show', $career));
})->with([
    ['get', 'season.show'],
    ['get', 'squad.edit'],
    ['get', 'cup.show'],
    ['get', 'play.show'],
    ['get', 'scouts.index'],
    ['get', 'youth.index'],
    ['get', 'transfers.index'],
    ['post', 'season.advance'],
    ['post', 'season.reset'],
    ['post', 'season.rollover'],
]);

it('leaves the shared league season alone when the owner hits advance or reset', function () {
    [$career, $owner] = ownedLeague();
    $season = app(EnsureLeagueSeason::class)->handle($career);

    $this->actingAs($owner)->post(route('season.advance'));
    $this->actingAs($owner)->post(route('season.advance'));
    $this->actingAs($owner)->post(route('season.reset'));

    expect(Season::query()->find($season->id))->not->toBeNull()
        ->and($season->fixtures()->where('played', true)->exists())->toBeFalse()
        ->and(Season::query()->where('career_id', $career->id)->count())->toBe(1);
});

it('never adopts a solo season left in the league career', function () {
    [$career, $owner] = ownedLeague();
    $solo = app(EnsureSeason::class)->handle($owner);

    $league = app(EnsureLeagueSeason::class)->handle($career);

    expect($league->id)->not->toBe($solo->id)
        ->and(Fixture::query()->where('season_id', $league->id)->whereNull('home_team_id')->exists())->toBeFalse();

    $round = app(CurrentRound::class)->handle($career);
    app(SubmitOrder::class)->handle($round, $career->seatFor($owner), '442', 'balanced', true);

    expect(app(ResolveRound::class)->handle($round))->toBeTrue();
});

it('tells the sidebar when the active career is a league', function () {
    [, $owner] = ownedLeague();
    $solo = User::factory()->create();

    $this->actingAs($owner)->get(route('careers.index'))
        ->assertInertia(fn (Assert $page) => $page->where('inLeague', true));

    $this->actingAs($solo)->get(route('careers.index'))
        ->assertInertia(fn (Assert $page) => $page->where('inLeague', false));
});

it('still lets a solo manager play their own season', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('season.show'))->assertOk();
});
