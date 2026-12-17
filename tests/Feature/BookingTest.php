<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\BookingEmailNotification\BookingEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_request_a_verified_provider_and_provider_can_accept(): void
    {
        Notification::fake();

        $this->seed(\Database\Seeders\ServiceCategorySeeder::class);
        $category = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $provider = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        $profile = ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);

        $this->actingAs($customer)->post('/customer/requests', [
            'provider_profile_id' => $profile->id,
            'service_category_id' => $category->id,
            'description' => 'Repair a leaking kitchen sink and replace the worn tap.',
            'city' => 'Ho',
            'address' => 'Market Road, Ho',
        ])->assertRedirect();

        $serviceRequest = ServiceRequest::firstOrFail();
        $this->assertDatabaseHas('bookings', ['service_request_id' => $serviceRequest->id, 'status' => 'pending']);

        $this->actingAs($provider)->patch('/provider/bookings/' . $serviceRequest->id, [
            'status' => 'accepted',
            'quoted_price' => 150,
        ])->assertRedirect();

        $this->assertDatabaseHas('service_requests', ['id' => $serviceRequest->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('bookings', ['service_request_id' => $serviceRequest->id, 'status' => 'accepted', 'quoted_price' => 150]);

        $this->actingAs($provider)->patch('/provider/bookings/'.$serviceRequest->id, [
            'status' => 'accepted',
            'quoted_price' => 175,
            'scheduled_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
        ])->assertRedirect();

        Notification::assertSentTo($customer, BookingEmailNotification::class, function ($notification) {
            return $notification->toMail((object) ['role' => 'customer', 'name' => 'Customer'])->subject
                === 'Your LocalPro booking request was sent';
        });
        Notification::assertSentTo($provider, BookingEmailNotification::class, function ($notification) {
            return $notification->toMail((object) ['role' => 'provider', 'name' => 'Provider'])->subject
                === 'New LocalPro booking request';
        });
        Notification::assertSentTo($customer, BookingEmailNotification::class, function ($notification) {
            return $notification->toMail((object) ['role' => 'customer', 'name' => 'Customer'])->subject
                === 'Your LocalPro request was accepted';
        });
        Notification::assertSentTo($customer, BookingEmailNotification::class, function ($notification) {
            $mail = $notification->toMail((object) ['role' => 'customer', 'name' => 'Customer']);

            return $mail->subject === 'Your LocalPro booking details were updated'
                && in_array('Updated quote: GHS 175.00', $mail->introLines, true);
        });
    }

    public function test_customer_cancellation_notifies_customer_and_provider_by_email(): void
    {
        Notification::fake();
        $this->seed(\Database\Seeders\ServiceCategorySeeder::class);
        $category = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $provider = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        $profile = ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);

        $this->actingAs($customer)->post('/customer/requests', [
            'provider_profile_id' => $profile->id,
            'service_category_id' => $category->id,
            'description' => 'Repair a leaking kitchen sink.',
            'city' => 'Ho',
        ])->assertRedirect();

        $serviceRequest = ServiceRequest::firstOrFail();

        $this->actingAs($customer)
            ->patch('/customer/requests/'.$serviceRequest->id.'/cancel')
            ->assertRedirect();

        Notification::assertSentTo($customer, BookingEmailNotification::class, function ($notification) {
            return $notification->toMail((object) ['role' => 'customer', 'name' => 'Customer'])->subject
                === 'Your LocalPro booking was cancelled';
        });
        Notification::assertSentTo($provider, BookingEmailNotification::class, function ($notification) {
            return $notification->toMail((object) ['role' => 'provider', 'name' => 'Provider'])->subject
                === 'A service request was cancelled';
        });
    }

    public function test_provider_decline_and_completion_email_the_customer(): void
    {
        Notification::fake();
        $this->seed(\Database\Seeders\ServiceCategorySeeder::class);
        $category = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $provider = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        $profile = ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);

        $this->actingAs($customer)->post('/customer/requests', [
            'provider_profile_id' => $profile->id,
            'service_category_id' => $category->id,
            'description' => 'Repair a leaking kitchen sink.',
            'city' => 'Ho',
        ])->assertRedirect();
        $declinedRequest = ServiceRequest::firstOrFail();

        $this->actingAs($provider)->patch('/provider/bookings/'.$declinedRequest->id, [
            'status' => 'declined',
        ])->assertRedirect();

        Notification::assertSentTo($customer, BookingEmailNotification::class, function ($notification) {
            return $notification->toMail((object) ['role' => 'customer', 'name' => 'Customer'])->subject
                === 'Update on your LocalPro service request';
        });

        $completedCustomer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($completedCustomer)->post('/customer/requests', [
            'provider_profile_id' => $profile->id,
            'service_category_id' => $category->id,
            'description' => 'Install a new kitchen tap.',
            'city' => 'Ho',
        ])->assertRedirect();
        $completedRequest = ServiceRequest::where('customer_id', $completedCustomer->id)->firstOrFail();

        $this->actingAs($provider)->patch('/provider/bookings/'.$completedRequest->id, [
            'status' => 'accepted',
            'quoted_price' => 150,
        ])->assertRedirect();
        $this->actingAs($provider)->patch('/provider/bookings/'.$completedRequest->id, [
            'status' => 'completed',
            'final_price' => 150,
        ])->assertRedirect();

        Notification::assertSentTo($completedCustomer, BookingEmailNotification::class, function ($notification) {
            return $notification->toMail((object) ['role' => 'customer', 'name' => 'Customer'])->subject
                === 'Your LocalPro service is complete';
        });
    }
}
