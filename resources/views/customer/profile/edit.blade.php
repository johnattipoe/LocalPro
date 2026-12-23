@extends('layouts.customer-portal.customer-portal')
@section('title', 'Edit profile')
@section('content')
@include('components.account-profile-styles.account-profile-styles')

<div class="account-profile-page">
    <div class="cp-page-heading">
        <div>
            <span class="cp-eyebrow">{{ __('ui.account_details') }}</span>
            <h1>{{ __('ui.my_profile') }}</h1>
            <p>Keep your contact details, service location, and account password up to date.</p>
        </div>
    </div>

    <section class="account-profile-hero" aria-label="Customer account summary">
        <div class="account-profile-identity">
            <span class="account-profile-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            <div class="account-profile-meta">
                <h2>{{ $user->name }}</h2>
                <p>{{ $user->email }}@if($user->phone) · {{ $user->phone }}@endif</p>
            </div>
        </div>
        <div class="account-profile-badges">
            <span class="account-profile-pill"><i data-lucide="user-round" aria-hidden="true"></i> {{ __('ui.customer') }}</span>
            <span class="account-profile-pill is-muted"><i data-lucide="map-pin" aria-hidden="true"></i> {{ $user->city ?: 'Ho' }}, Volta Region</span>
            <a class="account-profile-pill is-muted is-link" href="{{ route('customer.settings') }}"><i data-lucide="settings" aria-hidden="true"></i> {{ __('ui.settings') }}</a>
        </div>
    </section>

    <div class="account-profile-grid">
        <section class="account-profile-card" aria-labelledby="customer-profile-details-title">
            <header class="account-profile-card-header">
                <span class="account-profile-card-icon" aria-hidden="true"><i data-lucide="user-round"></i></span>
                <div>
                    <h3 id="customer-profile-details-title">{{ __('ui.personal_information') }}</h3>
                    <p>Update your name, email address, phone number, and preferred town.</p>
                </div>
            </header>
            <div class="account-profile-card-body">
                @if($errors->hasAny(['name', 'email', 'phone', 'city']))
                    <div class="account-profile-alert is-error" role="alert">Please check the profile fields below and try again.</div>
                @endif

                <form method="POST" action="{{ route('customer.profile.update') }}">
                    @csrf
                    @method('PUT')
                    <div class="account-profile-fields">
                        <div class="account-profile-field is-full">
                            <label for="customer-profile-name">{{ __('ui.name') }}</label>
                            <input id="customer-profile-name" name="name" required maxlength="120" value="{{ old('name', $user->name) }}">
                            @error('name')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                        <div class="account-profile-field is-full">
                            <label for="customer-profile-email">{{ __('ui.email') }}</label>
                            <input id="customer-profile-email" type="email" name="email" required maxlength="180" value="{{ old('email', $user->email) }}">
                            @error('email')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                        <div class="account-profile-field">
                            <label for="customer-profile-phone">{{ __('ui.phone') }}</label>
                            <input id="customer-profile-phone" name="phone" maxlength="32" value="{{ old('phone', $user->phone) }}" placeholder="Your phone number">
                            <small>A new phone number is saved after you verify it by SMS.</small>
                            @error('phone')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                        <div class="account-profile-field">
                            <label for="customer-profile-city">{{ __('ui.town') }}</label>
                            <select id="customer-profile-city" name="city">
                                @foreach($supportedCities as $city)
                                    <option value="{{ $city }}" @selected(old('city', $user->city) === $city)>{{ $city }}</option>
                                @endforeach
                            </select>
                            @error('city')<small class="account-profile-error" role="alert">{{ $message }}</small>@enderror
                        </div>
                    </div>
                    <div class="account-profile-actions">
                        <button class="account-profile-submit" type="submit">Save profile</button>
                    </div>
                </form>
            </div>
        </section>

        <section id="change-password" class="account-profile-card" aria-labelledby="customer-profile-password-title">
            <header class="account-profile-card-header">
                <span class="account-profile-card-icon is-security" aria-hidden="true"><i data-lucide="lock-keyhole"></i></span>
                <div>
                    <h3 id="customer-profile-password-title">Change password</h3>
                    <p>Choose a strong password of at least 8 characters to keep your account safe.</p>
                </div>
            </header>
            <div class="account-profile-card-body">
                @if(session('password_status'))
                    <div class="account-profile-alert" role="status">✓ {{ session('password_status') }}</div>
                @endif
                @if($errors->hasAny(['current_password', 'password']))
                    <div class="account-profile-alert is-error" role="alert">Please check your password entries and try again.</div>
                @endif

                <form method="POST" action="{{ route('customer.profile.password') }}">
                    @csrf
                    @method('PUT')
                    <div class="account-profile-fields is-single">
                        <x-password-toggle-input.password-toggle-input
                            id="customer-current-password"
                            name="current_password"
                            label="Current password"
                            autocomplete="current-password"
                            placeholder="Enter your current password"
                            :minlength="null"
                        />
                        <x-password-toggle-input.password-toggle-input
                            id="customer-new-password"
                            name="password"
                            label="New password"
                            autocomplete="new-password"
                            placeholder="Enter a new password"
                            hint="Minimum 8 characters, and different from your current password."
                        />
                        <x-password-toggle-input.password-toggle-input
                            id="customer-confirm-password"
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
