<?php

namespace App\Http\Controllers\Api\MobileAuthController;

use App\Http\Controllers\Controller\Controller;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Notifications\MobileResetPasswordNotification\MobileResetPasswordNotification;
use Illuminate\Http\Request;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class MobileAuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32'],
            'city' => ['required', 'in:Ho,Hohoe,Keta,Aflao'],
            'role' => ['required', 'in:customer,provider'],
            'profession' => ['required_if:role,provider', 'nullable', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        [$user, $token] = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'city' => $data['city'],
                'role' => $data['role'],
                'is_active' => true,
                'password' => Hash::make($data['password']),
            ]);

            if ($user->role === 'provider') {
                ProviderProfile::create([
                    'user_id' => $user->id,
                    'profession' => $data['profession'],
                    'city' => $data['city'],
                    'region' => 'Volta Region',
                    'verification_status' => 'pending',
                ]);
            }

            return [$user, $user->createToken('localpro-mobile')->plainTextToken];
        });

        return response()->json([
            'message' => 'Your LocalPro account is ready.',
            'token' => $token,
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function login(Request $request)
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
