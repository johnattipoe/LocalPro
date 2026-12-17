<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\ProviderVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use App\Notifications\ProviderVerificationEmailNotification\ProviderVerificationEmailNotification;
use Tests\TestCase;

class AdminProviderVerificationPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_review_provider_experience_and_uploaded_documents(): void
    {
        $disk = config('filesystems.default');
        Storage::fake($disk);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $provider = User::factory()->create([
            'role' => 'provider',
            'name' => 'Ama Provider',
            'email' => 'ama@example.test',
            'phone' => '0240000000',
            'is_active' => true,
        ]);
        $profile = ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Electrician',
            'city' => 'Ho',
            'years_experience' => 8,
            'experience_summary' => 'Eight years of electrical work in Ho.',
            'service_area' => 'Ho and nearby communities',
            'verification_status' => 'pending',
        ]);
        $path = 'provider-verifications/'.$profile->id.'/certificate.pdf';
        Storage::disk($disk)->put($path, '%PDF test');
        $document = ProviderVerification::create([
            'provider_profile_id' => $profile->id,
            'document_type' => 'professional_certificate',
            'document_path' => $path,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.providers.index'))
            ->assertOk()
            ->assertSee('Providers')
            ->assertDontSee('Provider verification')
            ->assertSee('data-lucide="briefcase-business"', false)
            ->assertDontSee('data-lucide="shield-check"', false)
            ->assertSee('Provider', false)
            ->assertSee('<th scope="col">Actions</th>', false)
            ->assertSee('data-open-provider-dialog="view-'.$profile->id.'"', false)
            ->assertSee('data-provider-dialog="view-'.$profile->id.'"', false)
            ->assertSee('Ama Provider')
            ->assertSee('8', false)
            ->assertSee('Eight years of electrical work in Ho.')
            ->assertSee('Ho and nearby communities')
            ->assertSee('Professional Certificate')
            ->assertSee(route('admin.verification.download', $document))
            ->assertSee('Approve')
            ->assertSee('Decline')
            ->assertSee('Deactivate')
            ->assertSee(route('admin.users.toggle', $provider));

        $this->actingAs($admin)
            ->get(route('admin.verification.download', $document))
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_admin_provider_list_handles_profiles_without_a_linked_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $orphanProfile = ProviderProfile::create([
            'user_id' => 99999,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.providers.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Deleted account')
            ->assertSee('Not available')
            ->assertSee('No linked account; account actions unavailable')
            ->assertSee('cannot be reviewed')
            ->assertDontSee('name="verification_status" value="approved"', false)
            ->assertDontSee('name="verification_status" value="rejected"', false);

        $this->actingAs($admin)
            ->from(route('admin.providers.index', ['status' => 'pending']))
            ->patch(route('admin.providers.update', $orphanProfile), ['verification_status' => 'approved'])
            ->assertRedirect(route('admin.providers.index', ['status' => 'pending']))
            ->assertSessionHasErrors('provider');
    }

    public function test_admin_can_search_and_paginate_the_provider_table(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        for ($index = 1; $index <= 16; $index++) {
            $provider = User::factory()->create([
                'role' => 'provider',
                'name' => sprintf('Reviewable Provider %02d', $index),
                'email' => sprintf('provider%02d@example.test', $index),
            ]);
            $profile = ProviderProfile::create([
                'user_id' => $provider->id,
                'profession' => 'Electrician',
                'city' => 'Ho',
                'verification_status' => 'pending',
            ]);
            $profile->created_at = now()->subMinutes($index);
            $profile->save();
        }

        $this->actingAs($admin)
            ->get(route('admin.providers.index', [
                'status' => 'pending',
                'search' => 'Reviewable',
                'page' => 2,
            ]))
            ->assertOk()
            ->assertSee('Reviewable Provider 16')
            ->assertDontSee('Reviewable Provider 01')
            ->assertSee('<td class="admin-provider-row-number">16</td>', false)
            ->assertSee('aria-label="Pagination Navigation"', false)
            ->assertSee('aria-current="page">2</span>', false)
            ->assertSee('status=approved&amp;search=Reviewable', false);
    }

    public function test_admin_provider_status_filters_show_the_matching_profiles(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        foreach (['pending', 'approved', 'rejected'] as $status) {
            $user = User::factory()->create([
                'role' => 'provider',
                'name' => ucfirst($status).' Provider',
            ]);
            ProviderProfile::create([
                'user_id' => $user->id,
                'profession' => 'Electrician',
                'city' => 'Ho',
                'verification_status' => $status,
            ]);
        }

        foreach (['pending', 'approved', 'rejected'] as $status) {
            $response = $this->actingAs($admin)
                ->get(route('admin.providers.index', ['status' => $status]))
                ->assertOk()
                ->assertSee(ucfirst($status).' Provider');

            foreach (['pending', 'approved', 'rejected'] as $otherStatus) {
                if ($otherStatus !== $status) {
                    $response->assertDontSee(ucfirst($otherStatus).' Provider');
                }
            }
        }

        $this->get(route('admin.providers.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee('Pending Provider')
            ->assertSee('Approved Provider')
            ->assertSee('Rejected Provider');
    }

    public function test_admin_can_deactivate_and_restore_a_provider_from_the_providers_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $provider = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Electrician',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.providers.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee('Deactivate')
            ->assertSee(route('admin.users.toggle', $provider));

        $this->patch(route('admin.users.toggle', $provider))
            ->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $provider->id, 'is_active' => false]);

        $this->get(route('admin.providers.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee('Restore');
    }

    public function test_provider_receives_email_when_admin_approves_or_rejects_verification(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $providers = [];

        foreach (['approved', 'rejected'] as $status) {
            $provider = User::factory()->create(['role' => 'provider', 'is_active' => true]);
            $profile = ProviderProfile::create([
                'user_id' => $provider->id,
                'profession' => 'Electrician',
                'city' => 'Ho',
                'verification_status' => 'pending',
            ]);
            ProviderVerification::create([
                'provider_profile_id' => $profile->id,
                'document_type' => 'professional_certificate',
                'document_path' => 'provider-verifications/'.$profile->id.'/certificate.pdf',
                'status' => 'pending',
            ]);

            $this->actingAs($admin)
                ->patch(route('admin.providers.update', $profile), ['verification_status' => $status])
                ->assertRedirect();

            $providers[$status] = $provider;
        }

        Notification::assertSentTo($providers['approved'], ProviderVerificationEmailNotification::class, function ($notification) {
            return $notification->toMail((object) ['name' => 'Provider'])->subject
                === 'Your LocalPro provider account was approved';
        });
        Notification::assertSentTo($providers['rejected'], ProviderVerificationEmailNotification::class, function ($notification) {
            return $notification->toMail((object) ['name' => 'Provider'])->subject
                === 'Update on your LocalPro provider application';
        });
    }
}
