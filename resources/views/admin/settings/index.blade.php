@extends('layouts.admin.admin')

@section('title', 'Platform settings | '.config('app.name'))

@section('content')
<section class="admin-content admin-settings-page">
    <div class="admin-page-heading">
        <div>
            <div class="eyebrow muted">PLATFORM CONFIGURATION</div>
            <h1>{{ __('ui.settings') }}</h1>
            <p class="request-intro">Manage LocalPro policies and review integration readiness. API credentials remain private in the application environment.</p>
        </div>
    </div>

    @if(session('status'))<div class="flash-note" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="admin-settings-errors" role="alert"><strong>Settings were not saved.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ route('admin.settings.update') }}" class="admin-settings-form">
        @csrf
        @method('PUT')

        <section class="admin-settings-section" aria-labelledby="settings-identity-heading">
            <div class="admin-settings-section-heading"><span class="admin-settings-icon">⌖</span><div><h2 id="settings-identity-heading">Platform identity &amp; service area</h2><p>Set the public details and towns shown across LocalPro.</p></div></div>
            <div class="admin-settings-fields">
                <label class="admin-settings-field">Platform name<input name="app_name" maxlength="80" required value="{{ old('app_name', $settings['app_name']) }}"></label>
                <label class="admin-settings-field">Service region<input name="service_region" maxlength="120" required value="{{ old('service_region', $settings['service_region']) }}"></label>
                <label class="admin-settings-field">Support email<input name="support_email" type="email" maxlength="180" value="{{ old('support_email', $settings['support_email']) }}" placeholder="support@example.com"></label>
                <label class="admin-settings-field">Support phone<input name="support_phone" type="tel" maxlength="32" value="{{ old('support_phone', $settings['support_phone']) }}" placeholder="+233 ..."></label>
                <div class="admin-settings-field admin-settings-field-full">
                    <span class="admin-settings-label">Supported towns</span>
                    <p class="admin-settings-help">These are used by registration, profiles, service requests and search filters.</p>
                    <div class="admin-settings-city-list" data-city-list>
                        @foreach(old('cities', $settings['cities']) as $city)
                            <div class="admin-settings-city-row"><input name="cities[]" maxlength="80" required value="{{ $city }}" aria-label="Supported town"><button type="button" class="admin-settings-remove-city" aria-label="Remove town" data-remove-city>&times;</button></div>
                        @endforeach
                    </div>
                    <button class="admin-settings-add-city" type="button" data-add-city>+ Add a town</button>
                </div>
            </div>
        </section>

        <section class="admin-settings-section" aria-labelledby="settings-access-heading">
            <div class="admin-settings-section-heading"><span class="admin-settings-icon settings-amber">✓</span><div><h2 id="settings-access-heading">Registration &amp; provider policies</h2><p>Control whether new accounts can be created. Provider approval remains part of the existing review workflow.</p></div></div>
            <label class="admin-settings-toggle">
                <span><strong>Accept new registrations</strong><small>Applies to customer and provider signup on web and mobile.</small></span>
                <input type="hidden" name="registration_open" value="0">
                <input type="checkbox" name="registration_open" value="1" @checked(old('registration_open', $settings['registration_open']))>
            </label>
            <div class="admin-settings-policy-links">
                <div><strong>Provider approval required</strong><span>Providers need admin approval before their profiles are listed and payouts are available.</span></div>
                <a href="{{ route('admin.providers.index', ['status' => 'pending']) }}">Review providers <span aria-hidden="true">→</span></a>
                <div><strong>Account suspension</strong><span>Admins can suspend or restore individual accounts from user management.</span></div>
                <a href="{{ route('admin.users.index') }}">Manage users <span aria-hidden="true">→</span></a>
            </div>
        </section>

        <section class="admin-settings-section" aria-labelledby="settings-finance-heading">
            <div class="admin-settings-section-heading"><span class="admin-settings-icon settings-purple">₵</span><div><h2 id="settings-finance-heading">Currency, commission &amp; payouts</h2><p>Financial controls affect provider balances and payout requests. Initial values preserve current behavior.</p></div></div>
            <div class="admin-settings-fields">
                <label class="admin-settings-field">Platform currency<div class="admin-settings-readonly">Ghana cedi (GHS / GH₵)<small>Currency is fixed because existing payments and Paystack transactions are denominated in GHS.</small></div></label>
                <label class="admin-settings-field">Provider commission (%)<input name="commission_percentage" type="number" min="0" max="50" step="0.01" required value="{{ old('commission_percentage', $settings['commission_percentage']) }}"><small>Deducted from paid booking balances before providers can request payouts.</small></label>
                <label class="admin-settings-field">Minimum payout (GH₵)<input name="minimum_payout" type="number" min="0" max="100000000" step="0.01" required value="{{ old('minimum_payout', $settings['minimum_payout']) }}"><small>Zero means no additional minimum.</small></label>
                <label class="admin-settings-field">Maximum payout (GH₵)<input name="maximum_payout" type="number" min="0.01" max="100000000" step="0.01" value="{{ old('maximum_payout', $settings['maximum_payout']) }}" placeholder="No extra maximum"><small>Blank means the provider’s available balance is the maximum.</small></label>
            </div>
            <div class="admin-settings-warning"><strong>Important:</strong> Changing commission recalculates unsettled provider balances using the current rate. Transfers still happen outside LocalPro.</div>
        </section>

        <section class="admin-settings-section" aria-labelledby="settings-otp-heading">
            <div class="admin-settings-section-heading"><span class="admin-settings-icon settings-blue">SMS</span><div><h2 id="settings-otp-heading">SMS &amp; phone verification</h2><p>Adjust OTP policy within guarded limits. Sailup credentials are never stored here.</p></div></div>
            <div class="admin-settings-fields admin-settings-fields-four">
                <label class="admin-settings-field">Code expiry (minutes)<input name="otp_expiry_minutes" type="number" min="5" max="30" step="1" required value="{{ old('otp_expiry_minutes', $settings['otp_expiry_minutes']) }}"></label>
                <label class="admin-settings-field">Wrong-code attempts<input name="otp_max_attempts" type="number" min="3" max="10" step="1" required value="{{ old('otp_max_attempts', $settings['otp_max_attempts']) }}"></label>
                <label class="admin-settings-field">Resend wait (seconds)<input name="otp_resend_cooldown_seconds" type="number" min="30" max="300" step="1" required value="{{ old('otp_resend_cooldown_seconds', $settings['otp_resend_cooldown_seconds']) }}"></label>
                <label class="admin-settings-field">SMS sends per hour<input name="otp_max_sends_per_hour" type="number" min="2" max="10" step="1" required value="{{ old('otp_max_sends_per_hour', $settings['otp_max_sends_per_hour']) }}"></label>
            </div>
        </section>

        <div class="admin-settings-savebar">
            <span>All changes are recorded with the administrator and timestamp.</span>
            <button type="submit" class="button">Save platform settings</button>
        </div>
    </form>

    <section class="admin-settings-section" aria-labelledby="settings-integrations-heading">
        <div class="admin-settings-section-heading"><span class="admin-settings-icon settings-gray">⚙</span><div><h2 id="settings-integrations-heading">Integration readiness</h2><p>Readiness is based on private configuration presence; secrets are never displayed or editable here.</p></div></div>
        <div class="admin-settings-integrations">
            @foreach($integrations as $name => $configured)
                <article class="admin-settings-integration">
                    <span class="admin-settings-integration-dot {{ $configured ? 'is-ready' : '' }}"></span>
                    <span>{{ $name }}</span>
                    <strong class="admin-settings-badge {{ $configured ? 'is-active' : 'is-pending' }}">{{ $configured ? 'Configured' : 'Setup needed' }}</strong>
                </article>
            @endforeach
        </div>
        <p class="admin-settings-help admin-settings-secret-note">For setup, update private environment values such as <code>SAILUP_API_KEY</code> and the registered sender ID in <code>SAILUP_SENDER</code>; then clear cached configuration if needed.</p>
    </section>

    <section class="admin-settings-section" aria-labelledby="settings-sms-deliveries-heading">
        <div class="admin-settings-section-heading"><span class="admin-settings-icon settings-gray">SMS</span><div><h2 id="settings-sms-deliveries-heading">Recent SMS submissions</h2><p>Latest 30 provider responses. Message text and phone numbers are not stored.</p></div></div>
        @if($smsDeliveries->isEmpty())
            <p class="admin-settings-empty">No SMS submissions have been recorded yet.</p>
        @else
            <div class="admin-settings-audit-list">
                @foreach($smsDeliveries as $delivery)
                    <article class="admin-settings-audit-row">
                        <div><strong>{{ $delivery->user?->name ?? 'Deleted user' }}</strong><span>{{ str($delivery->status)->title() }}@if($delivery->error_code) · {{ str($delivery->error_code)->replace('_', ' ') }}@endif</span></div>
                        <p>{{ $delivery->provider_message_id ?? 'No provider message ID' }}</p>
                        <time datetime="{{ $delivery->delivery_updated_at?->toIso8601String() ?? $delivery->created_at->toIso8601String() }}">{{ ($delivery->delivery_updated_at ?? $delivery->created_at)->format('M j, Y · g:i A') }}</time>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    <section class="admin-settings-section" aria-labelledby="settings-audit-heading">
        <div class="admin-settings-section-heading"><span class="admin-settings-icon settings-gray">↻</span><div><h2 id="settings-audit-heading">Recent settings activity</h2><p>Latest 30 changes made by administrators.</p></div></div>
        @if($changes->isEmpty())
            <p class="admin-settings-empty">No settings changes have been recorded yet.</p>
        @else
            <div class="admin-settings-audit-list">
                @foreach($changes as $change)
                    @php($oldValue = $change->decodedOldValue())
                    @php($newValue = $change->decodedNewValue())
                    <article class="admin-settings-audit-row">
                        <div><strong>{{ str($change->setting_key)->replace('_', ' ')->title() }}</strong><span>{{ $change->admin?->name ?? 'Deleted admin' }}</span></div>
                        <p><span>{{ is_array($oldValue) ? implode(', ', $oldValue) : ($oldValue === null ? 'Initial value' : $oldValue) }}</span><b aria-hidden="true">→</b><span>{{ is_array($newValue) ? implode(', ', $newValue) : $newValue }}</span></p>
                        <time datetime="{{ $change->created_at->toIso8601String() }}">{{ $change->created_at->format('M j, Y · g:i A') }}</time>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</section>
<script>
    (() => {
        const list = document.querySelector('[data-city-list]');
        const addButton = document.querySelector('[data-add-city]');
        if (!list || !addButton) return;

        addButton.addEventListener('click', () => {
            if (list.querySelectorAll('.admin-settings-city-row').length >= 20) return;
            const row = document.createElement('div');
            row.className = 'admin-settings-city-row';
            row.innerHTML = '<input name="cities[]" maxlength="80" required aria-label="Supported town" placeholder="Town name"><button type="button" class="admin-settings-remove-city" aria-label="Remove town" data-remove-city>&times;</button>';
            list.appendChild(row);
            row.querySelector('input').focus();
        });

        list.addEventListener('click', (event) => {
            const button = event.target.closest('[data-remove-city]');
            if (!button || list.querySelectorAll('.admin-settings-city-row').length <= 1) return;
            button.closest('.admin-settings-city-row').remove();
        });
    })();
</script>
@endsection
