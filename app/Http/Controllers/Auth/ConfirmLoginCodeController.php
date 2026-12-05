<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\SendLoginCode;
use App\Actions\Auth\VerifyLoginCode;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ConfirmLoginCodeController extends Controller
{
    public function send(Request $request, SendLoginCode $sendLoginCode): RedirectResponse
    {
        $sendLoginCode->handle($this->user($request));

        return back()->with('code_sent', true);
    }

    public function store(Request $request, VerifyLoginCode $verifyLoginCode): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string']]);

        if (! $verifyLoginCode->handle($this->user($request), $data['code'])) {
            return back()
                ->with('code_sent', true)
                ->withErrors(['code' => 'That code is invalid or has expired.']);
        }

        $request->session()->passwordConfirmed();

        return redirect()->intended(route('security.edit', absolute: false));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
