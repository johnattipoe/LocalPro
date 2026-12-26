<?php

namespace App\Http\Controllers\Api\MobileAuthController;

use App\Http\Controllers\Controller\Controller;
use App\Models\ProviderProfile;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use App\Notifications\MobileResetPasswordNotification\MobileResetPasswordNotification;
use App\Services\PhoneVerificationService\GhanaPhoneNumber;
use App\Services\PhoneVerificationService\PhoneVerificationService;
use App\Services\PlatformSettings\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class MobileAuthController extends Controller
{
    public function publicConfig(PlatformSettings $settings)
    {
        return response()->json([
            'app_name' => $settings->get('app_name'),
            'cities' => $settings->cities(),
            'registration_open' => (bool) $settings->get('registration_open'),
            'currency' => $settings->get('currency'),
        ]);
    }

    public function register(Request $request, PhoneVerificationService $verification)
    {
        if (! app(PlatformSettings::class)->get('registration_open')) {
            return response()->json(['message' => 'New account registration is temporarily closed. Please try again later.'], 403);
        }

        $normalizedPhone = GhanaPhoneNumber::normalize((string) $request->input('phone', ''));
        if ($normalizedPhone) {
            $request->merge(['phone' => $normalizedPhone]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', Rule::unique('users', 'phone')],
            'city' => ['required', app(PlatformSettings::class)->cityRule()],
            'role' => ['required', 'in:customer,provider'],
            'profession' => ['required_if:role,provider', 'nullable', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        if (! $normalizedPhone) {
            return response()->json(['message' => 'Enter a valid Ghanaian mobile number.'], 422);
        }

        $settings = app(PlatformSettings::class);
        $user = DB::transaction(function () use ($data, $normalizedPhone, $settings) {
            $user = User::create([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $normalizedPhone,
                'city' => $data['city'],
                'role' => $data['role'],
                'is_active' => true,
                'phone_verified' => false,
                'phone_verification_required' => true,
                'password' => Hash::make($data['password']),
            ]);

            if ($user->role === 'provider') {
                ProviderProfile::create([
                    'user_id' => $user->id,
                    'profession' => $data['profession'],
                    'city' => $data['city'],
                    'region' => $settings->get('service_region'),
                    'verification_status' => 'pending',
                ]);
            }

            return $user;
        });
        $result = $verification->send($user, $normalizedPhone, 'signup');

        return response()->json([
            'message' => $result['success']
                ? 'Enter the verification code sent to your phone.'
                : ($result['error'] ?? 'Your account is pending phone verification.'),
            'verification_required' => true,
            'challenge_token' => $result['challenge_token'] ?? null,
            'phone' => $normalizedPhone,
            'sms_sent' => $result['success'],
            'user' => $this->userPayload($user),
        ], 202);
    }

    public function login(Request $request, PhoneVerificationService $verification)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:180'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($credentials['email']))->first();
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json(['message' => 'Those details did not match an account.'], 422);
        }
        if (! $user->is_active) {
            return response()->json(['message' => 'This account is currently suspended.'], 403);
        }
        if ($user->phone_verification_required && ! $user->phone_verified) {
            if (! $user->phone) {
                return response()->json(['message' => 'Add your phone number on the LocalPro website to complete verification.'], 403);
            }
            $result = $verification->send($user, $user->phone, 'signup');

            return response()->json([
                'message' => $result['success']
                    ? 'Enter the verification code sent to your phone.'
                    : ($result['error'] ?? 'Phone verification is required.'),
                'verification_required' => true,
                'challenge_token' => $result['challenge_token'] ?? null,
                'phone' => $user->phone,
                'sms_sent' => $result['success'],
            ]);
        }

        return response()->json([
            'message' => 'Welcome back, '.$user->name.'.',
            'token' => $user->createToken('localpro-mobile')->plainTextToken,
            'user' => $this->userPayload($user),
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => 'You have been logged out.']);
    }

    public function exchangeSocialCode(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:120']]);
        $userId = Cache::pull('mobile_social_auth:'.hash('sha256', $data['code']));
        if (! $userId || is_array($userId)) {
            return response()->json(['message' => 'This social sign-in link expired or was already used. Please try again.'], 422);
        }
        $user = User::find($userId);
        abort_unless($user && $user->is_active, 403, 'This account cannot sign in.');
        return response()->json([
            'token' => $user->createToken('localpro-mobile-social')->plainTextToken,
            'user' => $this->userPayload($user),
            'verification_required' => (bool) $user->phone_verification_required && ! $user->phone_verified,
        ]);
    }

    public function exchangeCalendarCode(Request $request)
    {
        abort_unless($request->user()->is_active, 403, 'This account cannot connect Google Calendar.');
        $data = $request->validate(['code' => ['required', 'string', 'max:120']]);
        $payload = Cache::pull('mobile_social_auth:'.hash('sha256', $data['code']));
        abort_unless(is_array($payload) && ($payload['purpose'] ?? null) === 'calendar_link', 422, 'This Google Calendar connection expired or was already used.');
        abort_unless((int) ($payload['user_id'] ?? 0) === (int) $request->user()->id, 403, 'This connection was started for another LocalPro account.');
        abort_unless(is_string($payload['access_token'] ?? null) && $payload['access_token'] !== '', 422, 'Google did not provide a Calendar access token.');

        $connection = GoogleCalendarConnection::where('user_id', $request->user()->id)->first();
        if (! $connection) {
            $connection = (new GoogleCalendarConnection())->forceFill(['user_id' => $request->user()->id]);
        }
        $refreshToken = $payload['refresh_token'] ?? $connection->refresh_token;
        abort_unless(is_string($refreshToken) && $refreshToken !== '', 422, 'Google did not provide a refresh token. Reconnect and approve Calendar access.');
        $credentials = [
            'access_token' => $payload['access_token'],
            'refresh_token' => $refreshToken,
            'expires_at' => now()->addSeconds(max(60, (int) ($payload['expires_in'] ?? 3600))),
        ];
        $connection->forceFill($credentials)->save();

        return response()->json(['connected' => true, 'message' => 'Google Calendar is connected.']);
    }

    public function disconnectCalendar(Request $request)
    {
        GoogleCalendarConnection::where('user_id', $request->user()->id)->delete();

        return response()->json(['connected' => false, 'message' => 'Google Calendar is disconnected.']);
    }

    public function startSocialPhoneVerification(Request $request, PhoneVerificationService $verification)
    {
        $user = $request->user();
        abort_unless($user && $user->is_active, 403);
        abort_if($user->phone_verified, 422, 'Your phone number is already verified.');
        $data = $request->validate(['phone' => ['required', 'string', 'max:32']]);
        $phone = GhanaPhoneNumber::normalize($data['phone']);
        if (! $phone) {
            return response()->json(['message' => 'Enter a valid Ghanaian mobile number.'], 422);
        }
        $request->merge(['phone' => $phone]);
        $request->validate(['phone' => [Rule::unique('users', 'phone')->ignore($user->id)]]);
        $user->forceFill(['phone' => $phone])->save();
        $result = $verification->send($user, $phone, 'signup');
        if (empty($result['challenge_token'])) {
            return response()->json(['message' => $result['error'] ?? 'Could not start phone verification.'], 429);
        }
        return response()->json([
            'message' => $result['success'] ? 'Enter the code sent to your phone.' : ($result['error'] ?? 'Phone verification is required.'),
            'challenge_token' => $result['challenge_token'], 'phone' => $phone, 'sms_sent' => (bool) $result['success'],
        ]);
    }

    public function user(Request $request)
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function forgotPassword(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:180']]);

        try {
            Password::broker()->sendResetLink($data, function (User $user, string $token) {
                Notification::send($user, new MobileResetPasswordNotification($token));
            });
        } catch (TransportExceptionInterface $exception) {
            report($exception);
        }

        return response()->json([
            'message' => 'If an account exists for that email, password reset instructions will be sent shortly.',
        ]);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:180'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => \Illuminate\Support\Str::random(60),
            ])->save();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => __($status)], 422);
        }

        return response()->json(['message' => 'Your password has been reset. Sign in with your new password.']);
    }

    private function userPayload(User $user): array
    {
        $user->loadMissing('providerProfile');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'city' => $user->city,
            'profession' => $user->providerProfile?->profession,
            'verification_status' => $user->providerProfile?->verification_status,
        ];
    }
}
