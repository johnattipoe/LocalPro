<?php

namespace App\Http\Controllers\Customer\CustomerProfileController;

use App\Http\Controllers\Controller\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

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

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'city' => ['required', 'in:Ho,Hohoe,Keta,Aflao'],
        ]);
        $user->update($data);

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
        $user->update(['sms_notifications_enabled' => $data['sms_notifications_enabled'] ?? false]);

        return back()->with('status', $user->sms_notifications_enabled ? 'SMS notifications enabled.' : 'SMS notifications disabled.');
    }
}
