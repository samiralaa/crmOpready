<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\Auth;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Models\User;
use Modules\Core\Services\Invitations;

/**
 * "Forgot password" and the page that sets a new one (also used to accept
 * an invitation).
 */
class PasswordController
{
    public function forgot(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        // Same answer whether or not the email exists, so nobody can probe accounts.
        Password::sendResetLink(['email' => $data['email'], 'is_active' => true]);

        return back()->with('success', __('auth_flow.reset.sent'));
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'invite' => $request->boolean('invite'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'invite' => ['boolean'],
        ]);

        $invite = (bool) ($data['invite'] ?? false);
        $signedIn = null;

        $status = Password::broker($invite ? Invitations::BROKER : null)->reset(
            ['email' => $data['email'], 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $data['token'], 'is_active' => true],
            function (User $user, string $password) use ($invite, &$signedIn): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => $invite ? ($user->email_verified_at ?? now()) : $user->email_verified_at,
                ])->save();

                event(new PasswordReset($user));
                $signedIn = $user;
            },
        );

        if ($status !== Password::PASSWORD_RESET || $signedIn === null) {
            throw ValidationException::withMessages(['email' => __('auth_flow.reset.invalid')]);
        }

        Auth::login($signedIn);
        $request->session()->regenerate();

        return redirect('/app')->with('success', __($invite ? 'auth_flow.invite.welcome' : 'auth_flow.reset.done'));
    }
}
