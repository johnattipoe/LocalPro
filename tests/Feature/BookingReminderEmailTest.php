<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\BookingReminderEmailNotification\BookingReminderEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BookingReminderEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_upcoming_booking_reminder_emails_both_participants_once(): void
    {
        Notification::fake();
        $now = now()->startOfHour();
        $this->travelTo($now);
        $this->seed(\Database\Seeders\ServiceCategorySeeder::class);
        $category = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $providerUser = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        $profile = ProviderProfile::create([
            'user_id' => $providerUser->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);
        $serviceRequest = ServiceRequest::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $profile->id,
            'service_category_id' => $category->id,
            'description' => 'Repair a leaking kitchen sink.',
            'city' => 'Ho',
            'status' => 'accepted',
        ]);
        $booking = Booking::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $profile->id,
            'service_request_id' => $serviceRequest->id,
            'scheduled_at' => $now->copy()->addHours(24)->addMinutes(30),
            'status' => 'accepted',
        ]);

        $from = now()->addHours(24);
        $to = $from->copy()->addHour();
        $this->assertSame(1, Booking::where('scheduled_at', '>=', $from)
            ->where('scheduled_at', '<=', $to)
            ->where('status', 'accepted')
            ->whereHas('serviceRequest')
            ->whereNull('reminder_sent_at')
            ->count());

        Artisan::call('bookings:send-reminders', ['--hours' => 24]);
        $this->assertStringContainsString('Sent 1 booking reminder(s).', Artisan::output());
        Artisan::call('bookings:send-reminders', ['--hours' => 24]);

        $this->assertNotNull($booking->fresh()->reminder_sent_at);
        Notification::assertSentTo($customer, BookingReminderEmailNotification::class, function ($notification) use ($customer) {
            return $notification->toMail($customer)->subject === 'Reminder: your LocalPro booking is coming up';
        });
        Notification::assertSentTo($providerUser, BookingReminderEmailNotification::class, function ($notification) use ($providerUser) {
            return $notification->toMail($providerUser)->subject === 'Upcoming LocalPro booking reminder';
        });
        Notification::assertSentTimes(BookingReminderEmailNotification::class, 2);
        Notification::assertSentToTimes($customer, BookingReminderEmailNotification::class, 1);
        Notification::assertSentToTimes($providerUser, BookingReminderEmailNotification::class, 1);
    }
}
