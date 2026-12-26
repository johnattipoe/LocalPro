<?php

namespace App\Services\PhoneVerificationService;

use App\Models\PhoneVerificationChallenge;
use App\Models\User;
use App\Services\NotificationService\SmsService;
use App\Services\PlatformSettings\PlatformSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PhoneVerificationService
{
    public function __construct(private SmsService $sms, private PlatformSettings $settings) {}

    public function send(User $user, string $phone, string $purpose, ?PhoneVerificationChallenge $challenge = null): array
    {
        if (! in_array($purpose, ['signup', 'phone_change'], true)) {
            throw new \InvalidArgumentException('Unsupported phone verification purpose.');
        }

        $phone = GhanaPhoneNumber::normalize($phone) ?? throw new \InvalidArgumentException('Enter a valid Ghanaian mobile number.');
        $rateKey = 'phone-verification:'.$user->id.':'.$purpose;

        $maxSends = (int) $this->settings->get('otp_max_sends_per_hour');
        if (RateLimiter::tooManyAttempts($rateKey, $maxSends)) {
            return ['success' => false, 'error' => 'Too many verification messages. Please try again later.'];
        }

        if ($challenge && $challenge->last_sent_at->gt(now()->subSeconds((int) $this->settings->get('otp_resend_cooldown_seconds')))) {
            return ['success' => false, 'error' => 'Please wait a minute before requesting another code.'];
        }
        if ($challenge && $challenge->sends >= $maxSends) {
            return ['success' => false, 'error' => 'You have reached the resend limit. Please try again later.'];
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $rawToken = ($challenge?->id ?? Str::uuid()->toString()).'.'.Str::random(48);

        if ($challenge) {
            $challenge->forceFill([
                'phone' => $phone,
                'code_hash' => Hash::make($code),
                'token_hash' => Hash::make(Str::after($rawToken, '.')),
                'attempts' => 0,
                'sends' => $challenge->sends + 1,
                'expires_at' => now()->addMinutes((int) $this->settings->get('otp_expiry_minutes')),
                'last_sent_at' => now(),
            ])->save();
        } else {
            PhoneVerificationChallenge::where('user_id', $user->id)->where('purpose', $purpose)->delete();
            $challenge = PhoneVerificationChallenge::create([
                'id' => Str::before($rawToken, '.'),
                'user_id' => $user->id,
                'purpose' => $purpose,
                'phone' => $phone,
                'code_hash' => Hash::make($code),
                'token_hash' => Hash::make(Str::after($rawToken, '.')),
                'attempts' => 0,
                'sends' => 1,
                'expires_at' => now()->addMinutes((int) $this->settings->get('otp_expiry_minutes')),
                'last_sent_at' => now(),
            ]);
        }

        RateLimiter::hit($rateKey, 3600);
        $result = $this->sms->send($phone, "Your LocalPro verification code is {$code}. It expires in {$this->settings->get('otp_expiry_minutes')} minutes.", $user->id);

        return [
            'success' => $result['success'],
            'error' => $result['success'] ? null : 'We could not send your SMS. Check your number and try again shortly.',
            'challenge_token' => $rawToken,
            'challenge' => $challenge,
        ];
    }

    public function resend(User $user, string $rawToken): array
    {
        $challenge = $this->findChallenge($user, $rawToken);
        if (! $challenge) {
            return ['success' => false, 'error' => 'This verification session has expired. Start again to receive a new code.'];
        }

        $rateKey = 'phone-verification:'.$user->id.':'.$challenge->purpose;
        $maxSends = (int) $this->settings->get('otp_max_sends_per_hour');
        if (RateLimiter::tooManyAttempts($rateKey, $maxSends)) {
            return ['success' => false, 'error' => 'Too many verification messages. Please try again later.'];
        }
        if ($challenge->last_sent_at->gt(now()->subSeconds((int) $this->settings->get('otp_resend_cooldown_seconds')))) {
            return ['success' => false, 'error' => 'Please wait a minute before requesting another code.'];
        }
        if ($challenge->sends >= $maxSends) {
            return ['success' => false, 'error' => 'You have reached the resend limit. Please try again later.'];
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challenge->forceFill([
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'sends' => $challenge->sends + 1,
            'expires_at' => now()->addMinutes((int) $this->settings->get('otp_expiry_minutes')),
            'last_sent_at' => now(),
        ])->save();

        RateLimiter::hit($rateKey, 3600);
        $result = $this->sms->send($challenge->phone, "Your LocalPro verification code is {$code}. It expires in {$this->settings->get('otp_expiry_minutes')} minutes.", $user->id);

        return [
            'success' => $result['success'],
            'error' => $result['success'] ? null : 'We could not send your SMS. Check your number and try again shortly.',
            'challenge' => $challenge,
        ];
    }

    public function verify(User $user, string $rawToken, string $code): array
    {
        $challenge = $this->findChallenge($user, $rawToken);
        if (! $challenge) {
            return ['success' => false, 'error' => 'This verification session has expired. Request a new code.'];
        }

        return DB::transaction(function () use ($challenge, $user, $code) {
            $challenge = PhoneVerificationChallenge::whereKey($challenge->id)->lockForUpdate()->first();
            if (! $challenge) {
                return ['success' => false, 'error' => 'This verification session has expired. Request a new code.'];
            }
            if ($challenge->expires_at->isPast()) {
                return ['success' => false, 'error' => 'That code has expired. Request a new one.'];
            }
            if ($challenge->attempts >= (int) $this->settings->get('otp_max_attempts')) {
                return ['success' => false, 'error' => 'Too many incorrect codes. Request a new code.'];
            }
            if (! Hash::check($code, $challenge->code_hash)) {
                $challenge->increment('attempts');

                return ['success' => false, 'error' => 'That code is incorrect. Check it and try again.'];
            }

            $user->forceFill([
                'phone' => $challenge->phone,
                'phone_verified' => true,
                'phone_verification_required' => false,
            ])->save();
            PhoneVerificationChallenge::where('user_id', $user->id)->where('purpose', $challenge->purpose)->delete();

            return ['success' => true, 'purpose' => $challenge->purpose];
        });
    }

    public function findChallenge(User $user, string $rawToken): ?PhoneVerificationChallenge
    {
        [$id, $secret] = array_pad(explode('.', $rawToken, 2), 2, '');
        if ($id === '' || $secret === '') {
            return null;
        }

        $challenge = PhoneVerificationChallenge::whereKey($id)->where('user_id', $user->id)->first();

        return $challenge && Hash::check($secret, $challenge->token_hash) ? $challenge : null;
    }
}
