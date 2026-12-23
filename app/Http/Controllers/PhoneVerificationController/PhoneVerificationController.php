<?php

namespace App\Http\Controllers\PhoneVerificationController;

use App\Http\Controllers\Controller\Controller;
use App\Models\PhoneVerificationChallenge;
use App\Models\User;
use App\Notifications\WelcomeNotification\WelcomeNotification;
use App\Services\PhoneVerificationService\GhanaPhoneNumber;
use App\Services\PhoneVerificationService\PhoneVerificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class PhoneVerificationController extends Controller
{
    public function show(Request $request, PhoneVerificationService $verification)
    {
        $user = $request->user();
        $token = $request->session()->get('phone_verification_token');
        $challenge = is_string($token) ? $verification->findChallenge($user, $token) : null;
        if ((! $user->phone_verification_required || $user->phone_verified)
            && (! $challenge || $challenge->purpose !== 'phone_change')) {
            return redirect()->to($this->destination($user));
        }

        return view('auth.phone-verification.phone-verification', [
            'phone' => $challenge?->phone ?? $user->phone,
            'hasChallenge' => (bool) $challenge,
            'challenge' => $challenge,
            'message' => session('phone_verification_message'),
        ]);
    }

    public function send(Request $request, PhoneVerificationService $verification)
    {
        $user = $request->user();
        abort_unless($user->phone_verification_required && ! $user->phone_verified, 404);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
        ]);
        $phone = GhanaPhoneNumber::normalize($data['phone']);
        if (! $phone) {
            return back()->withErrors(['phone' => 'Enter a valid Ghanaian mobile number.'])->withInput();
        }

        $request->merge(['phone' => $phone]);
        $request->validate([
            'phone' => [Rule::unique('users', 'phone')->ignore($user->id)],
        ]);

        $result = $verification->send($user, $phone, 'signup');
        if (! empty($result['challenge_token'])) {
            $request->session()->put('phone_verification_token', $result['challenge_token']);
        }

        return redirect()->route('phone.verify')->with('phone_verification_message', $result['success']
            ? 'A verification code has been sent to your phone.'
            : ($result['error'] ?? 'We could not send your verification code.'));
    }

    public function resend(Request $request, PhoneVerificationService $verification)
    {
        $user = $request->user();
        $token = $request->session()->get('phone_verification_token');
        if (! is_string($token)) {
            return redirect()->route('phone.verify')->with('phone_verification_message', 'Enter your phone number to receive a verification code.');
        }

        $result = $verification->resend($user, $token);

        return redirect()->route('phone.verify')->with('phone_verification_message', $result['success']
            ? 'A new verification code has been sent.'
            : ($result['error'] ?? 'We could not resend your verification code.'));
    }

    public function verify(Request $request, PhoneVerificationService $verification)
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $token = $request->session()->get('phone_verification_token');
        if (! is_string($token)) {
            return redirect()->route('phone.verify')->with('phone_verification_message', 'Request a verification code first.');
        }

        $result = $verification->verify($request->user(), $token, $data['code']);
        if (! $result['success']) {
            return back()->withErrors(['code' => $result['error']])->withInput();
        }

        $request->session()->forget(['phone_verification_token', 'phone_verification_purpose']);
        if ($result['purpose'] === 'signup') {
            try {
                $request->user()->notify(new WelcomeNotification($request->user()->role));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return redirect()->intended($this->destination($request->user()))
            ->with('auth_success', $result['purpose'] === 'phone_change'
                ? 'Your new phone number has been verified.'
                : 'Your phone number is verified. Welcome to LocalPro.');
    }

    public function change(Request $request, PhoneVerificationService $verification)
    {
        $user = $request->user();
        $data = $request->validate(['phone' => ['required', 'string', 'max:32']]);
        $phone = GhanaPhoneNumber::normalize($data['phone']);
        if (! $phone) {
            return back()->withErrors(['phone' => 'Enter a valid Ghanaian mobile number.'])->withInput();
        }
        if ($phone === $user->phone) {
            return back()->withErrors(['phone' => 'Enter a different phone number.'])->withInput();
        }

        $request->merge(['phone' => $phone]);
        $request->validate(['phone' => [Rule::unique('users', 'phone')->ignore($user->id)]]);

        $result = $verification->send($user, $phone, 'phone_change');
        if (! empty($result['challenge_token'])) {
            $request->session()->put('phone_verification_token', $result['challenge_token']);
        }

        return redirect()->route('phone.verify')->with('phone_verification_message', $result['success']
            ? 'We sent a code to your new phone number. Your current number remains active until you verify it.'
            : ($result['error'] ?? 'We could not send your verification code.'));
    }

    public function mobileVerify(Request $request, PhoneVerificationService $verification)
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string', 'max:120'],
            'code' => ['required', 'digits:6'],
        ]);
        $challenge = $this->challengeForToken($data['challenge_token'], $verification);
        if (! $challenge) {
            return response()->json(['message' => 'This verification session has expired. Start again to receive a new code.'], 422);
        }

        $user = User::findOrFail($challenge->user_id);
        $result = $verification->verify($user, $data['challenge_token'], $data['code']);
        if (! $result['success']) {
            return response()->json(['message' => $result['error']], 422);
        }

        if ($result['purpose'] === 'phone_change') {
            return response()->json([
                'message' => 'Your new phone number has been verified.',
                'user' => $this->mobileUserPayload($user->fresh()),
            ]);
        }

        return response()->json([
            'message' => 'Your phone number is verified.',
            'token' => $user->createToken('localpro-mobile')->plainTextToken,
            'user' => $this->mobileUserPayload($user->fresh()),
        ]);
    }

    public function mobileResend(Request $request, PhoneVerificationService $verification)
    {
        $data = $request->validate(['challenge_token' => ['required', 'string', 'max:120']]);
        $challenge = $this->challengeForToken($data['challenge_token'], $verification);
        if (! $challenge) {
            return response()->json(['message' => 'This verification session has expired. Start again to receive a new code.'], 422);
        }

        $result = $verification->resend($challenge->user, $data['challenge_token']);

        return response()->json(
            ['message' => $result['success'] ? 'A new verification code has been sent.' : $result['error']],
            $result['success'] ? 200 : 429
        );
    }

    public function mobileChangePhone(Request $request, PhoneVerificationService $verification)
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32'],
        ]);
        $challenge = $this->challengeForToken($data['challenge_token'], $verification);
        if (! $challenge) {
            return response()->json(['message' => 'This verification session has expired. Start again to receive a new code.'], 422);
        }

        $phone = GhanaPhoneNumber::normalize($data['phone']);
        if (! $phone) {
            return response()->json(['message' => 'Enter a valid Ghanaian mobile number.'], 422);
        }

        $user = $challenge->user;
        if ($phone === $user->phone) {
            return response()->json(['message' => 'Enter a different phone number.'], 422);
        }

        $request->merge(['phone' => $phone]);
        $request->validate([
            'phone' => [Rule::unique('users', 'phone')->ignore($user->id)],
        ]);

        $result = $verification->send($user, $phone, $challenge->purpose, $challenge);

        if (empty($result['challenge_token'])) {
            return response()->json([
                'message' => $result['error'] ?? 'We could not update your phone number.',
            ], 429);
        }

        return response()->json([
            'message' => $result['success']
                ? 'A new verification code has been sent to your updated phone number.'
                : ($result['error'] ?? 'We could not send your verification code.'),
            'challenge_token' => $result['challenge_token'],
            'phone' => $phone,
            'sms_sent' => $result['success'],
        ]);
    }

    private function challengeForToken(string $token, PhoneVerificationService $verification): ?PhoneVerificationChallenge
    {
        [$id] = array_pad(explode('.', $token, 2), 2, '');
        $challenge = $id !== '' ? PhoneVerificationChallenge::find($id) : null;

        return $challenge && $verification->findChallenge($challenge->user, $token) ? $challenge : null;
    }

    private function destination(User $user): string
    {
        return match ($user->role) {
            'admin' => route('admin.dashboard'),
            'provider' => route('provider.dashboard'),
            default => route('services.index'),
        };
    }

    private function mobileUserPayload(User $user): array
    {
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
