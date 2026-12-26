@extends('layouts.admin.admin')

@section('title', 'User management | LocalPro')

@section('content')
<div class="admin-page-content admin-user-management">
    <div class="requests-heading">
        <div>
            <div class="eyebrow muted">ACCOUNT CONTROLS</div>
            <h1>User management</h1>
            <p>Search accounts and suspend or restore marketplace access.</p>
        </div>
    </div>

    @if(session('status'))
        <div class="flash-note">✓ {{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="flash-note admin-flash-error" role="alert">{{ $errors->first() }}</div>
    @endif

    <form class="admin-search" method="GET" action="{{ route('admin.users.index') }}">
        <input
            type="search"
            name="q"
            aria-label="Search users by name or email"
            value="{{ $search }}"
            maxlength="100"
            placeholder="Search name or email"
        >
        <select name="role" aria-label="Filter users by role">
            <option value="">All roles</option>
            @foreach(['customer' => 'Customer', 'provider' => 'Provider', 'admin' => 'Administrator'] as $role => $label)
                <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="account_status" aria-label="Filter users by account status">
            <option value="">All account statuses</option>
            <option value="active" @selected(($filters['account_status'] ?? '') === 'active')>Active</option>
            <option value="suspended" @selected(($filters['account_status'] ?? '') === 'suspended')>Suspended</option>
        </select>
        <button class="button" type="submit">Search</button>
        @if($search !== '' || ($filters['role'] ?? '') !== '' || ($filters['account_status'] ?? '') !== '')
            <a class="button button-secondary" href="{{ route('admin.users.index') }}">Clear</a>
        @endif
    </form>

    <div class="admin-table-wrap">
        <table class="admin-table admin-user-table">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">User</th>
                    <th scope="col">Role</th>
                    <th scope="col">Location</th>
                    <th scope="col">Account status</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $user)
                    <tr>
                        <td class="admin-user-row-number">{{ $users->firstItem() + $loop->index }}</td>
                        <td>
                            <strong>{{ $user->name }}</strong>
                            <small>{{ $user->email }}</small>
                        </td>
                        <td>
                            {{ ucfirst($user->role) }}
                            @if($user->providerProfile)
                                <small>{{ $user->providerProfile->profession }}</small>
                            @endif
                        </td>
                        <td>{{ $user->city ?: 'Location not set' }}</td>
                        <td>
                            <span class="status-pill {{ $user->is_active ? 'status-approved' : 'status-rejected' }}">
                                {{ $user->is_active ? 'Active' : 'Suspended' }}
                            </span>
                        </td>
                        <td>
                            <div class="admin-user-actions">
                                <button class="button button-secondary" type="button" data-open-user-dialog="view-{{ $user->id }}">View</button>
                                @if($user->role !== 'admin')
                                    <form method="POST" action="{{ route('admin.users.toggle', $user) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="button {{ $user->is_active ? 'button-secondary' : '' }}" type="submit">
                                            {{ $user->is_active ? 'Suspend' : 'Restore' }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="admin-empty">No matching users.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $users->links('vendor.pagination.admin-list') }}

    @foreach($users as $user)
        @include('admin.users.modals.view', ['user' => $user])
    @endforeach
</div>
@endsection
