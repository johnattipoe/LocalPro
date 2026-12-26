<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderPayout;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOperationalFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_users_by_role_and_account_status(): void
    {
        $admin = $this->admin();
        User::factory()->create(['role' => 'customer', 'name' => 'Active Customer', 'is_active' => true]);
        User::factory()->create(['role' => 'customer', 'name' => 'Suspended Customer', 'is_active' => false]);
        User::factory()->create(['role' => 'provider', 'name' => 'Active Provider', 'is_active' => true]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['role' => 'customer', 'account_status' => 'suspended']))
            ->assertOk()
            ->assertSee('Suspended Customer')
            ->assertDontSee('Active Customer')
            ->assertDontSee('Active Provider');
    }

    public function test_admin_can_filter_providers_by_linked_account_status(): void
    {
        $admin = $this->admin();
        $this->provider('Active Tradesperson', true);
        $this->provider('Suspended Tradesperson', false);

        $this->actingAs($admin)
            ->get(route('admin.providers.index', ['status' => 'pending', 'account_status' => 'suspended']))
            ->assertOk()
            ->assertSee('Suspended Tradesperson')
            ->assertDontSee('Active Tradesperson');
    }

    public function test_admin_can_filter_categories_by_visibility(): void
    {
        $admin = $this->admin();
        $this->category('Visible Electrical', true);
        $this->category('Hidden Carpentry', false);

        $this->actingAs($admin)
            ->get(route('admin.categories.index', ['visibility' => 'hidden']))
            ->assertOk()
            ->assertSee('Hidden Carpentry')
            ->assertDontSee('Visible Electrical');
    }

    public function test_admin_can_search_bookings_while_filtering_by_status(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create(['role' => 'customer']);
        $provider = $this->provider('Booking Search Provider');
        $category = $this->category('Pipe Repair');
        $this->booking($customer, $provider, $category, 'Repair a broken sink', 'pending');
        $this->booking($customer, $provider, $category, 'Repair a leaking roof', 'completed');

        $this->actingAs($admin)
            ->get(route('admin.bookings.index', ['q' => 'broken sink', 'status' => 'pending']))
            ->assertOk()
            ->assertSee('Repair a broken sink')
            ->assertDontSee('Repair a leaking roof');
    }

    public function test_admin_can_search_payments_and_filter_by_status(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create(['role' => 'customer']);
        $provider = $this->provider('Payment Search Provider');
        $category = $this->category('Payment Search Service');
        $booking = $this->booking($customer, $provider, $category, 'Payment test service');

        Payment::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'amount' => 80,
            'provider_reference' => 'PAY-NEEDS-REVIEW',
            'status' => 'failed',
        ]);
        Payment::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'amount' => 90,
            'provider_reference' => 'PAY-ALREADY-PAID',
            'status' => 'paid',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.payments.index', ['q' => 'PAY-NEEDS-REVIEW', 'status' => 'failed']))
            ->assertOk()
            ->assertSee('PAY-NEEDS-REVIEW')
            ->assertDontSee('PAY-ALREADY-PAID');
    }

    public function test_admin_can_search_payouts_and_filter_by_status(): void
    {
        $admin = $this->admin();
        $provider = $this->provider('Payout Search Provider');
        $requester = User::factory()->create(['role' => 'provider']);
        ProviderPayout::create([
            'provider_profile_id' => $provider->id,
            'requested_by' => $requester->id,
            'amount' => 100,
            'status' => 'requested',
            'transfer_reference' => 'TRANSFER-FILTER-ME',
        ]);
        ProviderPayout::create([
            'provider_profile_id' => $provider->id,
            'requested_by' => $requester->id,
            'amount' => 200,
            'status' => 'paid',
            'transfer_reference' => 'TRANSFER-OTHER',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.payouts.index', ['q' => 'TRANSFER-FILTER-ME', 'status' => 'requested']))
            ->assertOk()
            ->assertSee('TRANSFER-FILTER-ME')
            ->assertDontSee('TRANSFER-OTHER');
    }

    public function test_admin_can_filter_reviews_by_moderation_status_and_rating(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Review Customer']);
        $provider = $this->provider('Review Search Provider');
        $booking = $this->booking($customer, $provider, $this->category('Review Service'), 'Review test service');
        Review::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'rating' => 2,
            'comment' => 'Hidden review match',
            'status' => 'hidden',
        ]);
        Review::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'rating' => 5,
            'comment' => 'Published review match',
            'status' => 'published',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['status' => 'hidden', 'rating' => 2]))
            ->assertOk()
            ->assertSee('Hidden review match')
            ->assertDontSee('Published review match');
    }

    public function test_admin_can_search_and_filter_support_cases_inside_the_feedback_tab(): void
    {
        $admin = $this->admin();
        SupportTicket::create([
            'name' => 'Feedback Filter Contact',
            'email' => 'feedback-filter@example.test',
            'topic' => 'system_feedback',
            'message' => 'The feedback case should match this search.',
            'status' => 'resolved',
        ]);
        SupportTicket::create([
            'name' => 'Different Feedback Contact',
            'email' => 'different-feedback@example.test',
            'topic' => 'system_feedback',
            'message' => 'This feedback case should not match.',
            'status' => 'open',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.support.index', [
                'topic' => 'system_feedback',
                'q' => 'feedback case should match',
                'status' => 'resolved',
            ]))
            ->assertOk()
            ->assertSee('Feedback Filter Contact')
            ->assertDontSee('Different Feedback Contact');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function provider(string $name, bool $active = true): ProviderProfile
    {
        $user = User::factory()->create([
            'role' => 'provider',
            'name' => $name,
            'is_active' => $active,
        ]);

        return ProviderProfile::create([
            'user_id' => $user->id,
            'profession' => 'Tradesperson',
            'verification_status' => 'pending',
        ]);
    }

    private function category(string $name, bool $active = true): ServiceCategory
    {
        return ServiceCategory::create([
            'name' => $name,
            'slug' => str()->slug($name),
            'is_active' => $active,
        ]);
    }

    private function booking(
        User $customer,
        ProviderProfile $provider,
        ServiceCategory $category,
        string $description,
        string $status = 'pending'
    ): Booking {
        $serviceRequest = ServiceRequest::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'service_category_id' => $category->id,
            'description' => $description,
            'city' => 'Ho',
            'status' => $status,
        ]);

        return Booking::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'service_request_id' => $serviceRequest->id,
            'status' => $status,
        ]);
    }
}
