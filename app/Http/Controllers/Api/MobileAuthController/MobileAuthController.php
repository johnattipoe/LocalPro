<?php

namespace App\Http\Controllers\Api\MobileAuthController;

use App\Http\Controllers\Controller\Controller;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Notifications\MobileResetPasswordNotification\MobileResetPasswordNotification;
use App\Services\PhoneVerificationService\GhanaPhoneNumber;
use App\Services\PhoneVerificationService\PhoneVerificationService;
use App\Services\PlatformSettings\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\DB;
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
