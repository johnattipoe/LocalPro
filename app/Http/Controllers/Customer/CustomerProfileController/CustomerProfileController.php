<?php

namespace App\Http\Controllers\Customer\CustomerProfileController;

use App\Http\Controllers\Controller\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use App\Services\PhoneVerificationService\GhanaPhoneNumber;
use App\Services\PhoneVerificationService\PhoneVerificationService;
use App\Services\PlatformSettings\PlatformSettings;

class CustomerProfileController extends Controller
{
    public function settings(Request $request)
    {
        return view('customer.settings.settings', ['user' => $request->user()]);
    }

    public function edit(Request $request)
    {
        return view('customer.profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request, PhoneVerificationService $verification)
    {
        $user = $request->user();
        $normalizedPhone = filled($request->input('phone'))
            ? GhanaPhoneNumber::normalize((string) $request->input('phone'))
            : null;
        if ($normalizedPhone) {
            $request->merge(['phone' => $normalizedPhone]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'city' => ['required', app(PlatformSettings::class)->cityRule()],
        ]);
        if (filled($request->input('phone')) && ! $normalizedPhone) {
            return back()->withErrors(['phone' => 'Enter a valid Ghanaian mobile number.'])->withInput();
        }
        if ($normalizedPhone) {
            $request->validate(['phone' => [Rule::unique('users', 'phone')->ignore($user->id)]]);
        }
        unset($data['phone']);
        $user->update($data);

        if ($normalizedPhone && $normalizedPhone !== $user->phone) {
            $result = $verification->send($user, $normalizedPhone, 'phone_change');
            if (! empty($result['challenge_token'])) {
                $request->session()->put('phone_verification_token', $result['challenge_token']);
            }

            return redirect()->route('phone.verify')->with('phone_verification_message', $result['success']
                ? 'We sent a code to your new phone number. Your current number remains active until you verify it.'
                : ($result['error'] ?? 'We could not send your verification code.'));
        }

        return back()->with('status', 'Your profile has been updated.');
    }

    /**
     * Update the authenticated customer's password.
     */
    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        $request->user()->forceFill([
            'password' => Hash::make($data['password']),
        ])->save();

        return back()->with('password_status', 'Your password has been updated.');
    }

    public function toggleSms(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'sms_notifications_enabled' => ['sometimes', 'boolean'],
        ]);
        $enabled = (bool) ($data['sms_notifications_enabled'] ?? false);
        $user->forceFill([
            'sms_notifications_enabled' => $enabled,
            'sms_consent_at' => $enabled ? now() : null,
            'sms_consent_source' => $enabled ? 'customer_settings' : null,
        ])->save();

        return back()->with('status', $user->sms_notifications_enabled ? 'SMS notifications enabled.' : 'SMS notifications disabled.');
    }
}
