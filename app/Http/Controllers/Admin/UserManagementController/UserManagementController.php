<?php

namespace App\Http\Controllers\Admin\UserManagementController;

use App\Http\Controllers\Controller\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserManagementController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:customer,provider,admin'],
            'account_status' => ['nullable', 'in:active,suspended'],
        ]);
        $search = trim($validated['q'] ?? '');

        $users = User::with('providerProfile')
            ->when($validated['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when(isset($validated['account_status']), fn ($query) => $query->where('is_active', $validated['account_status'] === 'active'))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(fn ($query) => $query->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users, 'search' => $search, 'filters' => $validated]);
    }

    public function toggle(Request $request, User $user)
    {
        abort_if($request->user()->is($user) || $user->role === 'admin', 403);
        $user->update(['is_active' => ! $user->is_active]);
        return back()->with('status', $user->name . ' account ' . ($user->is_active ? 'restored.' : 'suspended.'));
    }
}
