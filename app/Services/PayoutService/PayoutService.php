<?php

namespace App\Services\PayoutService;

use App\Models\Payment;
use App\Models\ProviderPayout;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Services\NotificationService\NotificationService;
use App\Services\PlatformSettings\PlatformSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayoutService
{
    public function __construct(private NotificationService $notifications, private PlatformSettings $settings)
    {
    }

    public function availableAmount(ProviderProfile $provider): float
    {
        $collected = Payment::where('status', 'paid')
            ->whereHas('booking', fn ($query) => $query->where('provider_profile_id', $provider->id))
            ->sum('amount');

        $allocated = ProviderPayout::where('provider_profile_id', $provider->id)
            ->whereIn('status', ['requested', 'approved', 'paid'])
            ->sum('amount');

        $commissionRate = (float) $this->settings->get('commission_percentage');
        $commission = round((float) $collected * $commissionRate / 100, 2);

        return max(0, round((float) $collected - $commission - (float) $allocated, 2));
    }

    public function request(ProviderProfile $provider, User $user, float $amount): ProviderPayout
    {
        if ($provider->verification_status !== 'approved') {
            throw ValidationException::withMessages(['amount' => 'Your provider profile must be approved before requesting a payout.']);
        }

        return DB::transaction(function () use ($provider, $user, $amount) {
            $lockedProvider = ProviderProfile::whereKey($provider->id)->lockForUpdate()->firstOrFail();
            $available = $this->availableAmount($lockedProvider);
            if ($amount > $available) {
                throw ValidationException::withMessages(['amount' => 'The requested amount is above your currently available payment balance.']);
            }
            $minimum = (float) $this->settings->get('minimum_payout');
            if ($amount < $minimum) {
                throw ValidationException::withMessages(['amount' => 'The requested amount is below the current minimum payout.']);
            }
            $maximum = $this->settings->get('maximum_payout');
            if ($maximum !== null && $amount > (float) $maximum) {
                throw ValidationException::withMessages(['amount' => 'The requested amount is above the current maximum payout.']);
            }

            $payout = ProviderPayout::create([
                'provider_profile_id' => $lockedProvider->id,
                'requested_by' => $user->id,
                'amount' => number_format($amount, 2, '.', ''),
                'currency' => 'GHS',
                'status' => 'requested',
            ]);

            $this->notifications->send(
                $user,
                'Payout requested',
                'Your payout request for GHS '.number_format((float) $payout->amount, 2).' was submitted.',
                ['in_app', 'push', 'sms'],
                ['path' => '/earnings', 'payout_id' => $payout->id]
            );

            User::where('role', 'admin')->where('is_active', true)->get()->each(function (User $admin) use ($user, $payout) {
                $this->notifications->send(
                    $admin,
                    'Provider payout requested',
                    $user->name . ' requested GHS ' . number_format((float) $payout->amount, 2) . '.'
                );
            });

            return $payout;
        });
    }

    public function review(ProviderPayout $payout, User $admin, string $status, ?string $reference, ?string $note): void
    {
        DB::transaction(function () use ($payout, $admin, $status, $reference, $note) {
            $lockedPayout = ProviderPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            $allowed = [
                'requested' => ['approved', 'rejected'],
                'approved' => ['paid', 'rejected'],
            ];

            if (! in_array($status, $allowed[$lockedPayout->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'This payout has already been processed or cannot move to that status.']);
            }
            if ($status === 'paid' && ! $reference) {
                throw ValidationException::withMessages(['transfer_reference' => 'Add the external transfer reference before marking a payout as paid.']);
            }

            $lockedPayout->update([
                'status' => $status,
                'transfer_reference' => $status === 'paid' ? $reference : $lockedPayout->transfer_reference,
                'admin_note' => $note,
                'processed_at' => in_array($status, ['paid', 'rejected'], true) ? now() : null,
            ]);

            $lockedPayout->loadMissing('requester');
            $this->notifications->send(
                $lockedPayout->requester,
                'Payout request ' . $status,
                $status === 'paid'
                    ? 'Your payout was recorded as paid. Transfer reference: ' . $reference . '.'
                    : 'Your payout request was ' . $status . ($note ? ': ' . $note : '.'),
                ['in_app', 'push'], ['path' => '/earnings', 'payout_id' => $lockedPayout->id]
            );
            $smsStatus = match ($status) {
                'approved' => 'approved',
                'paid' => 'marked as paid',
                default => 'rejected',
            };
            $this->notifications->sendSms(
                $lockedPayout->requester,
                'Payout update: Your GHS '.number_format((float) $lockedPayout->amount, 2).' payout request was '.$smsStatus.'.'
            );
        });
    }
}
