<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\NewMessageEmailNotification\NewMessageEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MessageEmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_message_emails_the_other_booking_participant(): void
    {
        Notification::fake();
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $provider = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        $profile = ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);
        $serviceRequest = ServiceRequest::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $profile->id,
            'description' => 'Repair a leaking kitchen sink.',
            'city' => 'Ho',
            'status' => 'pending',
        ]);

        $this->actingAs($customer)
            ->post(route('messages.store', $serviceRequest), [
                'body' => 'I can be available tomorrow afternoon.',
            ])
            ->assertRedirect(route('messages.show', $serviceRequest));

        $this->assertDatabaseHas('messages', ['service_request_id' => $serviceRequest->id, 'recipient_id' => $provider->id]);
        Notification::assertSentTimes(NewMessageEmailNotification::class, 1);
        Notification::assertSentTo($provider, NewMessageEmailNotification::class, function ($notification) use ($customer) {
            return $notification->toMail((object) ['name' => 'Provider'])->subject
                === 'New LocalPro message from '.$customer->name;
        });
    }
}
