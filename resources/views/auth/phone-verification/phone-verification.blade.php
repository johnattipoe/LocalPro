@extends('layouts.app.app')
@section('title', 'Verify your phone | LocalPro')
@section('content')
@include('components.navbar.navbar')
<main class="phone-verify-page">
    <div class="phone-verify-glow phone-verify-glow-one" aria-hidden="true"></div>
    <div class="phone-verify-glow phone-verify-glow-two" aria-hidden="true"></div>
    <section class="phone-verify-card" aria-labelledby="phone-verify-title">
        <div class="phone-verify-heading">
            <img class="phone-verify-brandmark" src="{{ asset('logo/localpro-mark.png') }}" alt="LocalPro">
            <div class="phone-verify-heading-copy">
                <span class="phone-verify-eyebrow">{{ $challenge?->purpose === 'phone_change' ? 'NUMBER UPDATE' : 'ACCOUNT SECURITY' }}</span>
                <h1 id="phone-verify-title">{{ $challenge?->purpose === 'phone_change' ? 'Verify your new number' : 'Verify your phone' }}</h1>
                <p class="phone-verify-intro">A quick check to keep your LocalPro account safe.</p>
            </div>
        </div>

        @if($message)<div class="phone-verify-notice" role="status"><span aria-hidden="true">✓</span>{{ $message }}</div>@endif
        @if($errors->any())<div class="phone-verify-error" role="alert">{{ $errors->first() }}</div>@endif

        @if($hasChallenge)
            <div class="phone-verify-recipient">
                <span class="phone-verify-recipient-icon" aria-hidden="true">SMS</span>
                <span>Code sent to <strong>{{ substr($phone, 0, 5).'••••'.substr($phone, -3) }}</strong></span>
            </div>
            <form method="POST" action="{{ route('phone.verify.submit') }}" class="phone-verify-form">
                @csrf
                <label for="verification-code">Six-digit code</label>
                <input class="phone-verify-code" id="verification-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="------" aria-describedby="phone-code-hint" required autofocus>
                <span id="phone-code-hint" class="phone-verify-hint">The code expires in 10 minutes.</span>
                <button class="phone-verify-primary" type="submit">Verify and continue <span aria-hidden="true">→</span></button>
            </form>
            <div class="phone-verify-resend">
                <span>Didn't receive it?</span>
                <form method="POST" action="{{ route('phone.verify.resend') }}">@csrf<button type="submit">Send a new code</button></form>
            </div>
            <button class="phone-verify-change-trigger" type="button" aria-haspopup="dialog" aria-controls="phone-change-modal" data-phone-change-open>
                Wrong number? <span>Change it</span>
            </button>
            <dialog class="phone-verify-modal" id="phone-change-modal" aria-labelledby="phone-change-title">
                <section class="phone-verify-modal-card">
                    <button class="phone-verify-modal-close" type="button" aria-label="Close dialog" data-phone-change-close>&times;</button>
                    <div class="phone-verify-modal-icon" aria-hidden="true">↻</div>
                    <span class="phone-verify-eyebrow">UPDATE YOUR NUMBER</span>
                    <h2 id="phone-change-title">Wrong phone number?</h2>
                    <p>Enter the right number and we’ll send a fresh verification code. Your current number stays unchanged until it’s verified.</p>
                <form method="POST" action="{{ $challenge->purpose === 'phone_change' ? route('phone.change') : route('phone.verify.send') }}">
                    @csrf
                    <label for="replacement-phone">Ghana mobile number</label>
                        <input class="phone-verify-phone" id="replacement-phone" name="phone" type="tel" autocomplete="tel" placeholder="024 000 0000" required autofocus>
                        @error('phone')<span class="phone-verify-modal-error" role="alert">{{ $message }}</span>@enderror
                        <button class="phone-verify-primary" type="submit">Send me a new code <span aria-hidden="true">→</span></button>
                </form>
                </section>
            </dialog>
        @else
            <p class="phone-verify-intro phone-verify-send-copy">Enter your Ghana mobile number and we’ll text you a one-time code.</p>
            <form method="POST" action="{{ route('phone.verify.send') }}" class="phone-verify-form">
                @csrf
                <label for="verification-phone">Ghana mobile number</label>
                <input class="phone-verify-phone" id="verification-phone" name="phone" type="tel" autocomplete="tel" value="{{ old('phone', $phone) }}" placeholder="024 000 0000" required>
                <button class="phone-verify-primary" type="submit">Send verification code <span aria-hidden="true">→</span></button>
            </form>
        @endif

        <div class="phone-verify-footer"><span aria-hidden="true">•</span> Your number is only used to secure your account.</div>
        <form method="POST" action="{{ route('logout') }}" class="phone-verify-logout">@csrf<button type="submit">Sign out instead</button></form>
    </section>
</main>
<script>
    (() => {
        const modal = document.getElementById('phone-change-modal');
        const openButton = document.querySelector('[data-phone-change-open]');
        const closeButton = document.querySelector('[data-phone-change-close]');
        if (!(modal instanceof HTMLDialogElement) || !openButton || !closeButton) return;

        openButton.addEventListener('click', () => modal.showModal());
        closeButton.addEventListener('click', () => modal.close());
        modal.addEventListener('click', (event) => {
            if (event.target === modal) modal.close();
        });
    })();
</script>
@endsection
