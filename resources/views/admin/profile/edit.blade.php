@extends('layouts.admin.admin')

@section('title', __('ui.profile').' | LocalPro')

@section('content')
@include('components.account-profile-styles.account-profile-styles')

<div class="admin-page-content account-profile-page">
    <div class="requests-heading">
        <div>
            <div class="eyebrow muted">{{ __('ui.account_details') }}</div>
            <h1>{{ __('ui.my_profile') }}</h1>
            <p>Manage your administrator contact details and keep your account password secure.</p>
        </div>
    </div>

    <section class="account-profile-hero" aria-label="Administrator summary">
        <div class="account-profile-identity">
            <span class="account-profile-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            <div class="account-profile-meta">
                <h2>{{ $user->name }}</h2>
                <p>{{ $user->email }}@if($user->phone) · {{ $user->phone }}@endif</p>
            </div>
        </div>
        <div class="account-profile-badges">
            <span class="account-profile-pill"><i data-lucide="shield-check" aria-hidden="true"></i> {{ __('ui.administrator') }}</span>
            <span class="account-profile-pill is-muted"><i data-lucide="map-pin" aria-hidden="true"></i> {{ $user->city ?: 'Ho' }}, Volta Region</span>
        </div>
    </section>

    <div class="account-profile-grid">
        <section class="account-profile-card" aria-labelledby="admin-profile-details-title">
            <header class="account-profile-card-header">
                <span class="account-profile-card-icon" aria-hidden="true"><i data-lucide="user-round"></i></span>
                <div>
                    <h3 id="admin-profile-details-title">{{ __('ui.personal_information') }}</h3>
                    <p>Update the name, email, phone number, and town shown on your admin account.</p>
                </div>
            </header>
            <div class="account-profile-card-body">
                @if(session('status'))
                    <div class="account-profile-alert" role="status">✓ {{ session('status') }}</div>
                @endif
                @if($errors->hasAny(['name', 'email', 'phone', 'city']))
                    <div class="account-profile-alert is-error" role="alert">Please review the highlighted profile fields below.</div>
                @endif

                <form method="POST" action="{{ route('admin.profile.update') }}">
                    @csrf
                    @method('PUT')
                    <div class="account-profile-fields">
                        <div class="account-profile-field is-full">
                            <label for="admin-profile-name">{{ __('ui.name') }}</label>
                            <input id="admin-profile-name" name="name" required maxlength="120" value="{{ old('name', $user->name) }}">
                            @error('name')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                        <div class="account-profile-field is-full">
                            <label for="admin-profile-email">{{ __('ui.email') }}</label>
                            <input id="admin-profile-email" type="email" name="email" required maxlength="180" value="{{ old('email', $user->email) }}">
                            @error('email')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                        <div class="account-profile-field">
                            <label for="admin-profile-phone">{{ __('ui.phone') }}</label>
                            <input id="admin-profile-phone" name="phone" maxlength="32" value="{{ old('phone', $user->phone) }}" placeholder="Your phone number">
                            @error('phone')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                        <div class="account-profile-field">
                            <label for="admin-profile-city">{{ __('ui.town') }}</label>
                            <select id="admin-profile-city" name="city">
                                <option value="">Select town</option>
                                @foreach(['Ho', 'Hohoe', 'Keta', 'Aflao'] as $city)
                                    <option value="{{ $city }}" @selected(old('city', $user->city) === $city)>{{ $city }}</option>
                                @endforeach
                            </select>
                            @error('city')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                    </div>
                    <div class="account-profile-actions">
                        <button class="account-profile-submit" type="submit">{{ __('ui.save_changes') }}</button>
                    </div>
                </form>
            </div>
        </section>

        <section id="change-password" class="account-profile-card" aria-labelledby="admin-profile-password-title">
            <header class="account-profile-card-header">
                <span class="account-profile-card-icon is-security" aria-hidden="true"><i data-lucide="lock-keyhole"></i></span>
                <div>
                    <h3 id="admin-profile-password-title">Change password</h3>
                    <p>Use a strong password of at least 8 characters to protect your administrator access.</p>
                </div>
            </header>
            <div class="account-profile-card-body">
                @if(session('password_status'))
                    <div class="account-profile-alert" role="status">✓ {{ session('password_status') }}</div>
                @endif
                @if($errors->hasAny(['current_password', 'password']))
                    <div class="account-profile-alert is-error" role="alert">Please check your password entries and try again.</div>
                @endif

                <form method="POST" action="{{ route('admin.profile.password') }}">
                    @csrf
                    @method('PUT')
                    <div class="account-profile-fields is-single">
                        <x-password-toggle-input.password-toggle-input
                            id="admin-current-password"
                            name="current_password"
                            label="Current password"
                            autocomplete="current-password"
                            placeholder="Enter your current password"
                            :minlength="null"
                        />
                        <x-password-toggle-input.password-toggle-input
                            id="admin-new-password"
                            name="password"
                            label="New password"
                            autocomplete="new-password"
                            placeholder="Enter a new password"
                            hint="Minimum 8 characters, and different from your current password."
                        />
                        <x-password-toggle-input.password-toggle-input
                            id="admin-confirm-password"
                            name="password_confirmation"
                            label="Confirm new password"
                            autocomplete="new-password"
                            placeholder="Re-enter your new password"
                        />
                    </div>
                    <div class="account-profile-actions">
                        <button class="account-profile-submit is-security" type="submit">Update password</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
