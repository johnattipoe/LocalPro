<?php

namespace App\Http\Controllers\Auth\PasswordResetController;

use App\Http\Controllers\Controller\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use App\Models\User;
use Throwable;

class PasswordResetController extends Controller
{
    public function requestForm()
    {
        return view('auth.forgot-password.forgot-password');
    }

    public function sendLink(Request $request)
    {
        $request->validate(['email' => ['required', 'email', 'max:180']]);
        try {
            Password::sendResetLink($request->only('email'));
        } catch (Throwable $exception) {
            report($exception);
        }

        // Keep the response the same for known, unknown, and throttled email addresses.
        // That prevents this form from revealing which addresses have LocalPro accounts.
        $confirmation = config('mail.default') === 'log'
            ? 'If an account exists for that email, reset instructions are available in the local application log.'
            : 'If an account exists for that email, the application will attempt to send reset instructions. If they do not arrive, contact support.';

        return back()->with('status', $confirmation)->with('open_auth_modal', 'forgot');
    }

    public function resetForm(Request $request, string $token)
    {
        $email = $request->query('email');
        $user = is_string($email) ? User::where('email', $email)->first() : null;
        $tokenValid = $user !== null
            && Password::broker()->tokenExists($user, $token);

        return view('auth.reset-password.reset-password', [
            'token' => $token,
            'email' => $email,
            'tokenValid' => $tokenValid,
        ]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token'=>['required'], 'email'=>['required','email'],
            'password'=>['required','string','min:8','confirmed'],
        ]);
        $status = Password::reset($data, function ($user, $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }
}
