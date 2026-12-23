<?php

namespace App\Http\Controllers\Admin\AdminProfileController;

use App\Http\Controllers\Controller\Controller;
use App\Services\PlatformSettings\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminProfileController extends Controller
{
    /**
     * Show the administrator profile form.
     */
    public function edit(Request $request)
    {
        return view('admin.profile.edit', ['user' => $request->user()]);
    }

    /**
     * Update the authenticated administrator's profile details.
     */
    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'city' => ['nullable', app(PlatformSettings::class)->cityRule()],
        ]);

        $user->update($data);

        return back()->with('status', 'Your administrator profile has been updated.');
    }

    /**
     * Update the authenticated administrator's password.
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
}
