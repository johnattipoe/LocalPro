<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Notification;
use App\Models\ProviderProfile;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileCommunicationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_and_provider_can_message_on_their_request_but_others_cannot(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $providerUser = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        $outsider = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $profile = ProviderProfile::create([
            'user_id' => $providerUser->id,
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

        Sanctum::actingAs($customer);
        $sent = $this->postJson("/api/mobile/messages/{$serviceRequest->id}", ['body' => 'Can you visit on Friday?'])
            ->assertCreated()
            ->assertJsonPath('message.body', 'Can you visit on Friday?');
        $messageId = $sent->json('message.id');
        $this->assertDatabaseHas('messages', [
            'id' => $messageId,
            'service_request_id' => $serviceRequest->id,
            'sender_id' => $customer->id,
            'recipient_id' => $providerUser->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $providerUser->id,
            'title' => "New message from {$customer->name}",
        ]);
        $this->getJson('/api/mobile/messages')->assertOk()
            ->assertJsonPath('conversations.0.service_request_id', $serviceRequest->id)
            ->assertJsonPath('conversations.0.unread', 0);

        Sanctum::actingAs($providerUser);
        $this->getJson("/api/mobile/messages/{$serviceRequest->id}")
            ->assertOk()
            ->assertJsonPath('conversation.name', $customer->name)
            ->assertJsonPath('messages.0.body', 'Can you visit on Friday?');
        $this->assertTrue(Message::whereKey($messageId)->whereNotNull('read_at')->exists());

        Sanctum::actingAs($outsider);
        $this->getJson("/api/mobile/messages/{$serviceRequest->id}")->assertNotFound();
        $this->postJson("/api/mobile/messages/{$serviceRequest->id}", ['body' => 'I am not part of this job.'])->assertNotFound();
    }

    public function test_mobile_notifications_can_be_read_and_are_private_to_their_owner(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $otherUser = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $first = Notification::create(['user_id' => $user->id, 'title' => 'Booking updated', 'body' => 'Your provider accepted.']);
        $second = Notification::create(['user_id' => $user->id, 'title' => 'New message', 'body' => 'You have a new reply.']);
        $private = Notification::create(['user_id' => $otherUser->id, 'title' => 'Private notice', 'body' => 'Not yours.']);

        Sanctum::actingAs($user);
        $this->getJson('/api/mobile/notifications')->assertOk()
            ->assertJsonPath('unread_count', 2)
            ->assertJsonCount(2, 'notifications');

        Sanctum::actingAs($otherUser);
        $this->patchJson("/api/mobile/notifications/{$first->id}/read")->assertNotFound();

        Sanctum::actingAs($user);
        $this->patchJson("/api/mobile/notifications/{$first->id}/read")->assertOk();
        $this->postJson('/api/mobile/notifications/read-all')->assertOk();
        $this->assertDatabaseMissing('notifications', ['id' => $first->id, 'read_at' => null]);
        $this->assertDatabaseMissing('notifications', ['id' => $second->id, 'read_at' => null]);
        $this->assertDatabaseHas('notifications', ['id' => $private->id, 'read_at' => null]);
        $this->getJson('/api/mobile/notifications')->assertJsonPath('unread_count', 0);
    }
}
