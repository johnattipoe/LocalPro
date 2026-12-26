@extends('layouts.admin.admin')

@section('title', 'Providers | LocalPro')

@section('content')
<div class="admin-page-content admin-provider-management">
    <div class="requests-heading">
        <div>
            <div class="eyebrow muted">TRUST & SAFETY</div>
            <h1>Providers</h1>
            <p>Search provider profiles, review submitted documents, and manage approval status.</p>
        </div>
        <a class="button" href="{{ route('admin.providers.index', ['status' => 'pending', 'search' => $search]) }}">Pending review</a>
    </div>

    @if(session('status'))
        <div class="flash-note">✓ {{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="flash-note admin-flash-error" role="alert">{{ $errors->first() }}</div>
    @endif

    <nav class="filter-tabs" aria-label="Filter providers by verification status">
        @foreach(['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All providers'] as $key => $label)
            <a class="{{ $status === $key ? 'selected' : '' }}" href="{{ route('admin.providers.index', ['status' => $key, 'search' => $search, 'account_status' => $accountStatus]) }}">{{ $label }}</a>
        @endforeach
    </nav>

    <form class="admin-search" method="GET" action="{{ route('admin.providers.index') }}">
        <input type="hidden" name="status" value="{{ $status }}">
        <label class="sr-only" for="provider-search">Search providers</label>
        <input
            id="provider-search"
            type="search"
            name="search"
            value="{{ $search }}"
            maxlength="100"
            placeholder="Search name, email, profession, or location"
        >
        <select name="account_status" aria-label="Filter providers by account status">
            <option value="">All account statuses</option>
            <option value="active" @selected($accountStatus === 'active')>Active accounts</option>
            <option value="suspended" @selected($accountStatus === 'suspended')>Suspended accounts</option>
        </select>
        <button class="button" type="submit">Search</button>
        @if($search !== '' || $accountStatus !== '')
            <a class="button button-secondary" href="{{ route('admin.providers.index', ['status' => $status]) }}">Clear</a>
        @endif
    </form>

    <div class="admin-table-wrap">
        <table class="admin-table admin-provider-review-table">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Provider</th>
                    <th scope="col">Profession</th>
                    <th scope="col">Location</th>
                    <th scope="col">Documents</th>
                    <th scope="col">Status</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
        @forelse($providers as $provider)
            @php($providerName = $provider->user->name ?? 'Deleted account')
                    <tr>
                        <td class="admin-provider-row-number">{{ $providers->firstItem() + $loop->index }}</td>
                        <td>
                            <strong>{{ $providerName }}</strong>
                            <small>{{ $provider->user->email ?? 'Not available' }}</small>
                        </td>
                        <td>{{ $provider->profession }}</td>
                        <td>{{ $provider->city }}{{ $provider->region ? ', '.$provider->region : '' }}</td>
                        <td>{{ $provider->verifications_count }}</td>
                        <td><span class="status-pill status-{{ $provider->verification_status }}">{{ ucfirst($provider->verification_status) }}</span></td>
                        <td>
                            <div class="admin-provider-review-actions">
                                <button class="button button-secondary" type="button" data-open-provider-dialog="view-{{ $provider->id }}">View</button>
                                @if($provider->user && in_array($provider->verification_status, ['pending', 'rejected'], true))
                                    <form method="POST" action="{{ route('admin.providers.update', $provider) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="verification_status" value="approved">
                                        <button class="button" type="submit">{{ __('ui.approve') }}</button>
                                    </form>
                                @endif
                                @if($provider->user && in_array($provider->verification_status, ['pending', 'approved'], true))
                                    <form method="POST" action="{{ route('admin.providers.update', $provider) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="verification_status" value="rejected">
                                        <button class="button button-secondary provider-decline-button" type="submit">Decline</button>
                                    </form>
                                @endif
                                @if($provider->user)
                                    <form method="POST" action="{{ route('admin.users.toggle', $provider->user) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="button button-secondary provider-deactivate-button" type="submit" title="Deactivate this provider account without deleting its records">
                                            {{ $provider->user->is_active ? 'Deactivate' : 'Restore' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="admin-provider-unlinked-note" role="note">No linked account; account actions unavailable</span>
                                @endif
                            </div>
                        </td>
                    </tr>
        @empty
                    <tr>
                        <td colspan="7" class="admin-empty">
                            {{ $search !== '' ? 'No providers match your search.' : 'No '.($status === 'all' ? 'providers' : $status.' providers').' to show.' }}
                        </td>
                    </tr>
        @endforelse
            </tbody>
        </table>
    </div>

    {{ $providers->links('vendor.pagination.admin-list') }}
    @foreach($providers as $provider)
        @include('admin.providers.index.modals.view', ['provider' => $provider])
    @endforeach
</div>
@endsection
