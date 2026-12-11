<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class VerifyLoginCode
{
    public const MAX_ATTEMPTS = 5;

    public function handle(User $user, string $code): bool
    {
        if (! $user->login_code_hash || ! $user->login_code_expires_at) {
            return false;
        }

        if ($user->login_code_expires_at->isPast()) {
            return false;
        }

        if (! Hash::check($code, $user->login_code_hash)) {
            $this->recordMiss($user);

            return false;
        }

        $this->burn($user);

        return true;
    }

    private function recordMiss(User $user): void
    {
        $user->increment('login_code_attempts');

        if ($user->login_code_attempts >= self::MAX_ATTEMPTS) {
            $this->burn($user);
        }
    }

    private function burn(User $user): void
    {
        $user->forceFill([
            'login_code_hash' => null,
            'login_code_expires_at' => null,
            'login_code_attempts' => 0,
        ])->save();
    }
}
