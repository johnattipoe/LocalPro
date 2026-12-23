<?php

namespace App\Http\Controllers\Auth\RegisterController;

use App\Http\Controllers\Controller\Controller;
use App\Models\ProviderProfile;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\PhoneVerificationService\GhanaPhoneNumber;
use App\Services\PhoneVerificationService\PhoneVerificationService;
use App\Services\PlatformSettings\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class RegisterController extends Controller
{
    public function create()
    {
        $settings = app(PlatformSettings::class);

        return view('auth.register.register', [
            'categories' => ServiceCategory::where('is_active', true)->orderBy('sort_order')->get(),
            'registrationOpen' => $settings->get('registration_open'),
        ]);
    }

    public function store(Request $request, PhoneVerificationService $verification)
    {
        if (! app(PlatformSettings::class)->get('registration_open')) {
            return back()->withErrors(['registration' => 'New account registration is temporarily closed. Please try again later.'])->withInput();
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
            return back()->withErrors(['phone' => 'Enter a valid Ghanaian mobile number.'])->withInput();
        }

        $settings = app(PlatformSettings::class);
        $user = DB::transaction(function () use ($data, $normalizedPhone, $settings) {
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $normalizedPhone,
                'city' => $data['city'], 'role' => $data['role'], 'is_active' => true,
                'phone_verified' => false, 'phone_verification_required' => true,
                'password' => Hash::make($data['password']),
            ]);

            if ($data['role'] === 'provider') {
                ProviderProfile::create([
                    'user_id' => $user->id, 'profession' => $data['profession'], 'city' => $data['city'],
                    'region' => $settings->get('service_region'), 'verification_status' => 'pending',
                ]);
            }

            return $user;
        });

        auth()->login($user);
        $request->session()->regenerate();
        $result = $verification->send($user, $normalizedPhone, 'signup');
        if (! empty($result['challenge_token'])) {
            $request->session()->put('phone_verification_token', $result['challenge_token']);
        }

        return redirect()->route('phone.verify')->with('phone_verification_message', $result['success']
            ? 'A verification code has been sent to your phone.'
            : ($result['error'] ?? 'We could not send your verification code. You can try again below.'));
    }
}
