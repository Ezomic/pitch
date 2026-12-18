<?php

declare(strict_types=1);

use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function sendConfirmCode(User $user): string
{
    Mail::fake();

    test()->actingAs($user)->post(route('confirm-code.send'));

    $captured = null;
    Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$captured, $user) {
        $captured = $mail->code;

        return $mail->hasTo($user->email);
    });

    return $captured;
}

it('asks for a fresh code before showing the security page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('security.edit'))
        ->assertRedirect(route('password.confirm'));
});

it('asks for a fresh code once the confirmation window has passed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time() - config('auth.password_timeout') - 1])
        ->get(route('security.edit'))
        ->assertRedirect(route('password.confirm'));
});

it('refuses to disable two-factor authentication without a fresh code', function () {
    $user = User::factory()->create([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->actingAs($user)
        ->delete(route('two-factor.disable'))
        ->assertRedirect(route('password.confirm'));

    expect($user->refresh()->two_factor_secret)->not->toBeNull();
});

it('refuses to register a passkey without a fresh code', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('passkey.registration-options'))
        ->assertStatus(423);
});

it('refuses to delete the account without a fresh code', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->delete(route('profile.destroy'))
        ->assertRedirect(route('password.confirm'));

    expect($user->fresh())->not->toBeNull();
});

it('renders the code confirmation page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('password.confirm'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ConfirmLoginCode')
            ->where('email', $user->email)
            ->where('codeSent', false),
        );
});

it('confirms with an emailed code and returns to the security page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('security.edit'));
    $code = sendConfirmCode($user);

    $this->actingAs($user)
        ->post(route('confirm-code.store'), ['code' => $code])
        ->assertRedirect(route('security.edit', absolute: false));

    $this->actingAs($user)->get(route('security.edit'))->assertOk();
});

it('rejects a wrong confirmation code', function () {
    $user = User::factory()->create();
    $code = sendConfirmCode($user);

    $this->actingAs($user)
        ->post(route('confirm-code.store'), ['code' => $code === '000000' ? '111111' : '000000'])
        ->assertSessionHasErrors('code');

    $this->actingAs($user)
        ->get(route('security.edit'))
        ->assertRedirect(route('password.confirm'));
});
