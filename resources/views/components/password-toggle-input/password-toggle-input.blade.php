@props([
    'id',
    'name',
    'label',
    'autocomplete' => 'new-password',
    'placeholder' => '',
    'hint' => null,
    'minlength' => 8,
    'required' => true,
])

<div class="account-profile-field">
    <label for="{{ $id }}">{{ $label }}</label>
    <div class="account-profile-password-wrap">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="password"
            @if($required) required @endif
            @if($minlength) minlength="{{ $minlength }}" @endif
            autocomplete="{{ $autocomplete }}"
            placeholder="{{ $placeholder }}"
        >
        <button
            type="button"
            class="account-profile-eye"
            data-account-password-toggle
            aria-label="Toggle {{ strtolower($label) }} visibility"
            aria-pressed="false"
        >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path class="eye-open" d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
                <circle class="eye-open" cx="12" cy="12" r="3"/>
                <path class="eye-closed" d="M9.88 9.88a3 3 0 1 0 4.24 4.24M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61M2 2l20 20"/>
            </svg>
        </button>
    </div>
    @if($hint)
        <small class="account-profile-hint">{{ $hint }}</small>
    @endif
    @error($name)
        <small class="account-profile-error" role="alert">{{ $message }}</small>
    @enderror
</div>
