@extends('layouts.provider-portal.provider-portal')
@section('title', 'Account settings')
@section('content')
@include('components.account-profile-styles.account-profile-styles')
@php($profile = $user->providerProfile)

<div class="account-profile-page">
    <div class="pp-page-heading">
        <div>
            <span class="pp-eyebrow">{{ __('ui.account_preferences') }}</span>
            <h1>{{ __('ui.settings') }}</h1>
            <p>Update your login details and keep your provider account password secure.</p>
        </div>
    </div>

    <section class="account-profile-hero" aria-label="Provider account summary">
        <div class="account-profile-identity">
            <span class="account-profile-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            <div class="account-profile-meta">
                <h2>{{ $user->name }}</h2>
                <p>{{ $user->email }}@if($profile?->profession) · {{ $profile->profession }}@endif</p>
            </div>
        </div>
        <div class="account-profile-badges">
            <span class="account-profile-pill"><i data-lucide="briefcase-business" aria-hidden="true"></i> {{ __('ui.service_provider') }}</span>
            @if($profile)
                <span class="account-profile-pill is-muted"><i data-lucide="map-pin" aria-hidden="true"></i> {{ $profile->city ?: 'Ho' }}, Volta Region</span>
                <a class="account-profile-pill is-muted is-link" href="{{ route('provider.profile.edit') }}"><i data-lucide="user-round" aria-hidden="true"></i> {{ __('ui.my_profile') }}</a>
            @endif
        </div>
    </section>

    <div class="account-profile-grid">
        <section class="account-profile-card" aria-labelledby="provider-account-info-title">
            <header class="account-profile-card-header">
                <span class="account-profile-card-icon" aria-hidden="true"><i data-lucide="user-round"></i></span>
                <div>
                    <h3 id="provider-account-info-title">Account information</h3>
                    <p>Your name and email are used for sign-in and customer notifications.</p>
                </div>
            </header>
            <div class="account-profile-card-body">
                @if($errors->hasAny(['name', 'email', 'phone']))
                    <div class="account-profile-alert is-error" role="alert">Please check your account details below and try again.</div>
                @endif

                <form method="POST" action="{{ route('provider.settings.update') }}">
                    @csrf
                    @method('PUT')
                    <div class="account-profile-fields is-single">
                        <div class="account-profile-field">
                            <label for="account-name">Full name</label>
                            <input id="account-name" name="name" autocomplete="name" maxlength="120" required value="{{ old('name', $user->name) }}">
                            @error('name')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                        <div class="account-profile-field">
                            <label for="account-email">Email address</label>
                            <input id="account-email" type="email" name="email" autocomplete="email" maxlength="255" required value="{{ old('email', $user->email) }}">
                            @error('email')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                        <div class="account-profile-field">
                            <label for="account-phone">Phone number</label>
                            <input id="account-phone" type="tel" name="phone" autocomplete="tel" maxlength="32" value="{{ old('phone', $user->phone) }}" placeholder="024 000 0000">
                            <small>We’ll verify a new number by SMS before changing it.</small>
                            @error('phone')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                    </div>
                    <div class="account-profile-actions">
                        <button class="account-profile-submit" type="submit">Save account details</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="account-profile-card" aria-labelledby="provider-sms-title">
            <header class="account-profile-card-header">
                <span class="account-profile-card-icon" aria-hidden="true"><i data-lucide="message-square"></i></span>
                <div>
                    <h3 id="provider-sms-title">SMS booking updates</h3>
                    <p>Opt in to request, booking, payout, cancellation, and reminder updates by SMS. A verified phone number is required; you can opt out here at any time.</p>
                </div>
            </header>
            <div class="account-profile-card-body">
                @if(session('status'))
                    <div class="account-profile-alert" role="status">✓ {{ session('status') }}</div>
                @endif
                <form method="POST" action="{{ route('provider.settings.sms') }}">
                    @csrf
                    @method('PATCH')
                    <label class="account-profile-field">
                        <span><input type="checkbox" name="sms_notifications_enabled" value="1" {{ $user->sms_notifications_enabled && $user->sms_consent_at ? 'checked' : '' }}> I agree to receive LocalPro SMS updates</span>
                    </label>
                    <div class="account-profile-actions">
                        <button class="account-profile-submit" type="submit">Save SMS preference</button>
                    </div>
                </form>
            </div>
        </section>

        <section id="change-password" class="account-profile-card" aria-labelledby="provider-password-title">
            <header class="account-profile-card-header">
                <span class="account-profile-card-icon is-security" aria-hidden="true"><i data-lucide="lock-keyhole"></i></span>
                <div>
                    <h3 id="provider-password-title">Change password</h3>
                    <p>Use a strong password of at least 8 characters to protect your business account.</p>
                </div>
            </header>
            <div class="account-profile-card-body">
                @if(session('password_status'))
                    <div class="account-profile-alert" role="status">✓ {{ session('password_status') }}</div>
                @endif
                @if($errors->hasAny(['current_password', 'password', 'new_password']))
                    <div class="account-profile-alert is-error" role="alert">Please check your password entries and try again.</div>
                @endif

                <form method="POST" action="{{ route('provider.settings.password') }}">
                    @csrf
                    @method('PUT')
                    <div class="account-profile-fields is-single">
                        <x-password-toggle-input.password-toggle-input
                            id="provider-current-password"
                            name="current_password"
                            label="Current password"
                            autocomplete="current-password"
                            placeholder="Enter your current password"
                            :minlength="null"
                        />
                        <x-password-toggle-input.password-toggle-input
                            id="provider-new-password"
                            name="password"
                            label="New password"
                            autocomplete="new-password"
                            placeholder="Enter a new password"
                            hint="Minimum 8 characters, and different from your current password."
                        />
                        <x-password-toggle-input.password-toggle-input
                            id="provider-confirm-password"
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
