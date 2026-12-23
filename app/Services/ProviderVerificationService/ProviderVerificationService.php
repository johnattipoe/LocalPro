<?php

namespace App\Services\ProviderVerificationService;

use App\Models\ProviderProfile;
use App\Models\ProviderVerification;
use App\Models\User;
use App\Notifications\ProviderVerificationEmailNotification\ProviderVerificationEmailNotification;
use App\Services\NotificationService\NotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProviderVerificationService
{
    public function __construct(private NotificationService $notifications)
    {
    }

    public function submit(ProviderProfile $profile, string $documentType, UploadedFile $document): ProviderVerification
    {
        $configuredDisk = config('filesystems.default');
        $disk = in_array($configuredDisk, ['r2', 's3'], true) ? $configuredDisk : 'private_uploads';
        $path = $document->store('provider-verifications/' . $profile->id, $disk, ['visibility' => 'private']);
        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The provider verification document could not be stored.');
        }

        try {
            $verification = ProviderVerification::create([
                'provider_profile_id' => $profile->id,
                'document_type' => $documentType,
                'document_path' => $path,
                'document_disk' => $disk,
                'status' => 'pending',
            ]);
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }

        User::where('role', 'admin')->where('is_active', true)->get()->each(function (User $admin) use ($profile) {
            $this->notifications->send(
                $admin,
                'Provider verification submitted',
                $profile->user->name . ' submitted documents for review.'
            );
        });

        return $verification;
    }

    public function review(ProviderProfile $profile, User $reviewer, string $status): void
    {
        DB::transaction(function () use ($profile, $reviewer, $status) {
            $lockedProfile = ProviderProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();

            if ($status === 'approved' && ! $lockedProfile->verifications()->whereIn('status', ['pending', 'approved'])->exists()) {
                throw ValidationException::withMessages([
                    'verification_status' => 'The provider must submit identity documentation before approval.',
                ]);
            }

            $lockedProfile->update(['verification_status' => $status]);
            $lockedProfile->verifications()->where('status', 'pending')->update([
                'status' => $status,
                'reviewer_id' => $reviewer->id,
                'reviewed_at' => now(),
            ]);
        });

        $profile->loadMissing('user');
        $this->notifications->send(
            $profile->user,
            'Provider verification ' . $status,
            'Your LocalPro provider verification was ' . $status . '. Sign in to review your provider dashboard for next steps.',
            ['in_app', 'push'], ['path' => '/profile?section=verification']
        );

        try {
            Notification::send(
                $profile->user,
                new ProviderVerificationEmailNotification($status)
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
