<?php

use App\Http\Controllers\Auth\ConfirmLoginCodeController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])
        ->middleware('password.confirm')
        ->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware('password.confirm')
        ->name('security.edit');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::post('user/confirm-code', [ConfirmLoginCodeController::class, 'send'])
        ->middleware('throttle:confirm-code')
        ->name('confirm-code.send');
    Route::post('user/confirm-code/verify', [ConfirmLoginCodeController::class, 'store'])
        ->middleware('throttle:confirm-code')
        ->name('confirm-code.store');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
