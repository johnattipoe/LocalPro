<?php

namespace App\Http\Controllers\Auth\GoogleAuthController;

use App\Http\Controllers\Controller\Controller;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Services\PlatformSettings\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request)
    {
        $role = $request->query('role', 'customer');
        $role = in_array($role, ['customer', 'provider'], true) ? $role : 'customer';
        $request->session()->put('google_registration_role', $role);
        if ($request->boolean('mobile')) {
            $request->session()->put('mobile_google_auth', true);
        }
        if ($request->boolean('calendar') && $request->boolean('mobile') && $request->integer('link_user_id') > 0) {
            $request->session()->put('mobile_google_calendar_user_id', $request->integer('link_user_id'));
        }

        if (! config('services.google.client_id') || ! config('services.google.client_secret')) {
            return back()->withErrors(['google' => 'Google sign-in is not configured yet. You can sign in with your email and password.']);
        }

        $driver = Socialite::driver('google');
        if ($request->boolean('calendar') && $request->boolean('mobile')) {
            $driver->scopes(['https://www.googleapis.com/auth/calendar.events'])
                ->with(['access_type' => 'offline', 'prompt' => 'consent']);
        }

        return $driver->redirect();
    }

    public function callback(Request $request, PlatformSettings $settings)
    {
        $mobileAuth = (bool) $request->session()->pull('mobile_google_auth', false);
        $calendarUserId = $request->session()->pull('mobile_google_calendar_user_id');
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable $exception) {
            Log::warning('Google sign-in could not be completed.', ['exception' => get_class($exception)]);
            $request->session()->forget('google_registration_role');

            return redirect()->route('login')->withErrors([
                'google' => 'Google could not sign you in. Please try again or use your email and password.',
            ]);
        }

        $raw = $googleUser->getRaw();
        $email = strtolower(trim((string) $googleUser->getEmail()));
        $googleId = (string) $googleUser->getId();
        $emailVerified = filter_var(
            $raw['email_verified'] ?? $raw['verified_email'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );

        if (! $googleId || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $emailVerified) {
            $request->session()->forget('google_registration_role');

            return redirect()->route('login')->withErrors([
                'google' => 'Google did not provide a verified email address. Please use your email and password.',
            ]);
        }

        if ($calendarUserId) {
            $code = Str::random(48);
            Cache::put('mobile_social_auth:'.hash('sha256', $code), [
                'purpose' => 'calendar_link',
                'user_id' => (int) $calendarUserId,
                'google_id' => $googleId,
                'access_token' => $googleUser->token,
                'refresh_token' => $googleUser->refreshToken,
                'expires_in' => $googleUser->expiresIn,
            ], now()->addMinute());

            return redirect('localpro://oauth?code='.urlencode($code));
        }

        $role = $request->session()->pull('google_registration_role', 'customer');
        $role = in_array($role, ['customer', 'provider'], true) ? $role : 'customer';

        $user = DB::transaction(function () use ($googleUser, $googleId, $email, $role, $settings) {
            $user = User::where('google_id', $googleId)->lockForUpdate()->first();

            if (! $user) {
                $user = User::whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            }

            if ($user && $user->google_id && ! hash_equals((string) $user->google_id, $googleId)) {
                return null;
            }

            if (! $user) {
                if (! $settings->get('registration_open')) {
                    return ['registration_closed' => true];
                }

                $city = $settings->cities()[0];
                $user = User::create([
                    'name' => Str::limit(trim((string) $googleUser->getName()) ?: Str::before($email, '@'), 120, ''),
                    'email' => $email,
                    'city' => $city,
                    'role' => $role,
                    'phone_verification_required' => true,
                    'phone_verified' => false,
                    'password' => Hash::make(Str::random(64)),
                ]);
                $user->forceFill(['google_id' => $googleId, 'email_verified_at' => now()])->save();

                if ($role === 'provider') {
                    ProviderProfile::create([
                        'user_id' => $user->id,
                        'profession' => 'Other',
                        'city' => $city,
                        'region' => $settings->get('service_region'),
                        'verification_status' => 'pending',
                    ]);
                }

                return $user;
            }

            $user->google_id = $googleId;
            $user->email_verified_at ??= now();
            $user->save();

            return $user;
        });

        if (is_array($user) && ($user['registration_closed'] ?? false)) {
            return redirect()->route('login')->withErrors([
                'google' => 'New account registration is temporarily closed. Existing accounts can still sign in.',
            ]);
        }

        if (! $user || ! $user->is_active) {
            return redirect()->route('login')->withErrors([
                'google' => 'This account cannot sign in with that Google account. Please use your email and password or contact support.',
            ]);
        }

        if ($mobileAuth) {
            $code = Str::random(48);
            Cache::put('mobile_social_auth:'.hash('sha256', $code), $user->id, now()->addMinute());
            return redirect('localpro://oauth?code='.urlencode($code));
        }

        Auth::login($user);
        $request->session()->regenerate();

        if ($user->phone_verification_required && ! $user->phone_verified) {
            return redirect()->route('phone.verify');
        }

        if ($user->role === 'admin') {
            return redirect()->route('admin.dashboard');
        }

        if ($user->role === 'provider') {
            return redirect()->route('provider.dashboard')->with('auth_success', 'You signed in with Google. Complete your professional profile and verification to appear in search.');
        }

        return redirect()->route('services.index')->with('auth_success', 'You signed in with Google. Welcome to LocalPro.');
    }
}
