<?php

namespace App\Http\Controllers\Provider\ProviderSettingsController;

use App\Http\Controllers\Controller\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use App\Services\PhoneVerificationService\GhanaPhoneNumber;
use App\Services\PhoneVerificationService\PhoneVerificationService;

class ProviderSettingsController extends Controller
{
    public function edit(Request $request)
    {
        return view('provider.settings.edit', ['user' => $request->user()]);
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
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'current_password' => ['required_with:new_password', 'nullable', 'current_password'],
            'new_password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);
        if (filled($request->input('phone')) && ! $normalizedPhone) {
            return back()->withErrors(['phone' => 'Enter a valid Ghanaian mobile number.'])->withInput();
        }
        if ($normalizedPhone) {
            $request->validate(['phone' => [Rule::unique('users', 'phone')->ignore($user->id)]]);
        }

        $user->name = $data['name'];
        $user->email = $data['email'];
        if (! empty($data['new_password'])) {
            $user->password = Hash::make($data['new_password']);
        }
        $user->save();

        if ($normalizedPhone && $normalizedPhone !== $user->phone) {
            $result = $verification->send($user, $normalizedPhone, 'phone_change');
            if (! empty($result['challenge_token'])) {
                $request->session()->put('phone_verification_token', $result['challenge_token']);
            }

            return redirect()->route('phone.verify')->with('phone_verification_message', $result['success']
                ? 'We sent a code to your new phone number. Your current number remains active until you verify it.'
                : ($result['error'] ?? 'We could not send your verification code.'));
        }

        return back()->with('status', 'Your account settings have been updated.');
    }

    /**
     * Update the authenticated provider's password.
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
        $data = $request->validate([
            'sms_notifications_enabled' => ['sometimes', 'boolean'],
        ]);
        $user = $request->user();
        $enabled = (bool) ($data['sms_notifications_enabled'] ?? false);
        $user->forceFill([
            'sms_notifications_enabled' => $enabled,
            'sms_consent_at' => $enabled ? now() : null,
            'sms_consent_source' => $enabled ? 'provider_settings' : null,
        ])->save();

        return back()->with('status', $user->sms_notifications_enabled ? 'SMS notifications enabled.' : 'SMS notifications disabled.');
    }
}
