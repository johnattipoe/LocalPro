<style>
    .account-profile-page {
        display: grid;
        gap: 18px;
        max-width: 1120px;
    }
    .account-profile-hero {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        flex-wrap: wrap;
        padding: 20px 22px;
        border: 1px solid #dfeae8;
        border-radius: 14px;
        background: linear-gradient(115deg, #ffffff 0%, #f5fbf9 65%, #eaf6f2 100%);
        box-shadow: 0 5px 18px rgba(23, 58, 81, 0.05);
    }
    .account-profile-identity {
        display: flex;
        align-items: center;
        gap: 15px;
        min-width: 0;
    }
    .account-profile-avatar {
        width: 60px;
        height: 60px;
        flex: none;
        display: grid;
        place-items: center;
        overflow: hidden;
        border-radius: 16px;
        background: linear-gradient(145deg, #098e75, #065f50);
        color: #ffffff;
        font-size: 24px;
        font-weight: 800;
        box-shadow: 0 8px 18px rgba(7, 135, 111, 0.22);
    }
    .account-profile-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .account-profile-meta {
        min-width: 0;
    }
    .account-profile-meta h2 {
        margin: 0 0 3px;
        color: #102d42;
        font-size: 19px;
        font-weight: 800;
        letter-spacing: -0.02em;
    }
    .account-profile-meta p {
        margin: 0;
        color: #60758a;
        font-size: 13px;
        overflow-wrap: anywhere;
    }
    .account-profile-badges {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .account-profile-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        border: 1px solid #cce9df;
        border-radius: 999px;
        background: #ffffff;
        color: #077b65;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
    }
    .account-profile-pill svg {
        width: 14px;
        height: 14px;
    }
    .account-profile-pill.is-muted {
        border-color: #dde7ee;
        color: #466177;
    }
    .account-profile-pill.is-link:hover {
        border-color: #07876f;
        background: #f2fbf8;
    }
    .account-profile-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.95fr);
        gap: 18px;
        align-items: start;
    }
    .account-profile-card {
        border: 1px solid #e2ebef;
        border-radius: 14px;
        background: #ffffff;
        box-shadow: 0 5px 18px rgba(23, 58, 81, 0.05);
        overflow: hidden;
    }
    .account-profile-card-header {
        display: flex;
        align-items: flex-start;
        gap: 13px;
        padding: 18px 22px;
        border-bottom: 1px solid #edf2f6;
        background: #fbfdfe;
    }
    .account-profile-card-icon {
        width: 40px;
        height: 40px;
        flex: none;
        display: grid;
        place-items: center;
        border-radius: 11px;
        background: #e1f5ee;
        color: #07876f;
    }
    .account-profile-card-icon.is-security {
        background: #e7f1ff;
        color: #2176d2;
    }
    .account-profile-card-icon svg {
        width: 19px;
        height: 19px;
    }
    .account-profile-card-header h3 {
        margin: 0 0 3px;
        color: #102d42;
        font-size: 16px;
        font-weight: 800;
        letter-spacing: -0.02em;
    }
    .account-profile-card-header p {
        margin: 0;
        color: #60758a;
        font-size: 12.5px;
        line-height: 1.5;
    }
    .account-profile-card-body {
        padding: 20px 22px 22px;
    }
    .account-profile-alert {
        display: flex;
        align-items: center;
        gap: 9px;
        margin-bottom: 16px;
        padding: 11px 14px;
        border: 1px solid #c6ebd8;
        border-radius: 10px;
        background: #effbf5;
        color: #087559;
        font-size: 13px;
        font-weight: 600;
    }
    .account-profile-alert.is-error {
        border-color: #f3c8cb;
        background: #fff5f6;
        color: #b4363f;
    }
    .account-profile-fields {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px 16px;
    }
    .account-profile-fields.is-single {
        grid-template-columns: 1fr;
    }
    .account-profile-field {
        display: grid;
        gap: 6px;
    }
    .account-profile-field.is-full {
        grid-column: 1 / -1;
    }
    .account-profile-field label {
        color: #1d3f58;
        font-size: 12.5px;
        font-weight: 700;
    }
    .account-profile-field input,
    .account-profile-field select {
        width: 100%;
        height: 42px;
        padding: 0 12px;
        border: 1px solid #d7e3eb;
        border-radius: 9px;
        background: #ffffff;
        color: #102d42;
        font: inherit;
        font-size: 13.5px;
        outline: none;
        transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }
    .account-profile-field input:focus,
    .account-profile-field select:focus {
        border-color: #07876f;
        box-shadow: 0 0 0 3px rgba(7, 135, 111, 0.13);
    }
    .account-profile-password-wrap {
        position: relative;
        display: flex;
        align-items: center;
    }
    .account-profile-password-wrap input {
        padding-right: 42px;
    }
    .account-profile-eye {
        position: absolute;
        right: 6px;
        width: 32px;
        height: 32px;
        display: grid;
        place-items: center;
        border: 0;
        border-radius: 7px;
        background: transparent;
        color: #60758a;
        cursor: pointer;
    }
    .account-profile-eye:hover {
        background: #eef5f7;
        color: #102d42;
    }
    .account-profile-eye svg {
        width: 16px;
        height: 16px;
    }
    .account-profile-eye .eye-closed {
        display: none;
    }
    .account-profile-eye.is-visible .eye-open {
        display: none;
    }
    .account-profile-eye.is-visible .eye-closed {
        display: block;
    }
    .account-profile-hint {
        color: #70869a;
        font-size: 11.5px;
        line-height: 1.45;
    }
    .account-profile-error {
        color: #b4363f;
        font-size: 12px;
        font-weight: 600;
    }
    .account-profile-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1px solid #edf2f6;
    }
    .account-profile-submit {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 41px;
        padding: 0 18px;
        border: 0;
        border-radius: 9px;
        background: linear-gradient(100deg, #07876f, #066e5b);
        color: #ffffff;
        font: inherit;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 6px 14px rgba(7, 135, 111, 0.2);
        transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
    }
    .account-profile-submit:hover {
        transform: translateY(-1px);
        box-shadow: 0 9px 18px rgba(7, 135, 111, 0.25);
        filter: brightness(1.03);
    }
    .account-profile-submit.is-security {
        background: linear-gradient(100deg, #1b6fd1, #155ab0);
        box-shadow: 0 6px 14px rgba(27, 111, 209, 0.2);
    }
    .account-profile-submit.is-security:hover {
        box-shadow: 0 9px 18px rgba(27, 111, 209, 0.26);
    }
    @media (max-width: 980px) {
        .account-profile-grid {
            grid-template-columns: 1fr;
        }
    }
    @media (max-width: 600px) {
        .account-profile-fields {
            grid-template-columns: 1fr;
        }
        .account-profile-card-header,
        .account-profile-card-body {
            padding-inline: 16px;
        }
    }
</style>

<script>
if (!window.__localproAccountPasswordToggleBound) {
    window.__localproAccountPasswordToggleBound = true;
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-account-password-toggle]');
        if (!button) return;
        var wrap = button.closest('.account-profile-password-wrap');
        var input = wrap ? wrap.querySelector('input') : null;
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.classList.toggle('is-visible', show);
        button.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
}
</script>
