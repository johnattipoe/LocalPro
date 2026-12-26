<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderPayout;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\Review;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalListFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_search_requests_and_filter_by_status(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $provider = $this->provider('Requests Provider');
        $category = $this->category('Plumbing');
        $this->serviceRequest($customer, $provider, $category, 'Repair a leaking pipe', 'pending');
        $this->serviceRequest($customer, $provider, $category, 'Install a new tap', 'completed');

        $this->actingAs($customer)
            ->get(route('customer.requests.index', ['q' => 'leaking pipe', 'status' => 'pending']))
            ->assertOk()
            ->assertSee('Repair a leaking pipe')
            ->assertDontSee('Install a new tap');
    }

    public function test_customer_can_search_bookings_and_filter_by_status(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $provider = $this->provider('Bookings Provider');
        $pendingRequest = $this->serviceRequest($customer, $provider, $this->category('Breaker Repair'), 'Replace a breaker', 'pending');
        $completedRequest = $this->serviceRequest($customer, $provider, $this->category('Ceiling Fan Installation'), 'Install a ceiling fan', 'completed');
        $this->booking($customer, $provider, $pendingRequest, 'pending');
        $this->booking($customer, $provider, $completedRequest, 'completed');

        $this->actingAs($customer)
            ->get(route('customer.bookings.index', ['q' => 'breaker', 'status' => 'pending']))
            ->assertOk()
            ->assertSee('Breaker Repair')
            ->assertDontSee('Ceiling Fan Installation');
    }

    public function test_customer_can_filter_payment_history_by_status_and_reference(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $provider = $this->provider('Payments Provider');
        $category = $this->category('Painting');
        $serviceRequest = $this->serviceRequest($customer, $provider, $category, 'Paint a bedroom', 'completed');
        $booking = $this->booking($customer, $provider, $serviceRequest, 'completed');
        Payment::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'amount' => 123,
            'provider_reference' => 'CUSTOMER-PAYMENT-REF',
            'status' => 'paid',
        ]);
        Payment::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'amount' => 456,
            'provider_reference' => 'OTHER-CUSTOMER-PAYMENT',
            'status' => 'failed',
        ]);

        $this->actingAs($customer)
            ->get(route('customer.payments.index', ['q' => 'CUSTOMER-PAYMENT-REF', 'status' => 'paid']))
            ->assertOk()
            ->assertSee('123.00')
            ->assertDontSee('456.00');
    }

    public function test_customer_can_search_reviews_and_filter_by_rating(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $provider = $this->provider('Reviews Provider');
        $category = $this->category('Carpentry');
        $serviceRequest = $this->serviceRequest($customer, $provider, $category, 'Fix a door', 'completed');
        $booking = $this->booking($customer, $provider, $serviceRequest, 'completed');
        Review::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'rating' => 4,
            'comment' => 'Helpful and punctual',
            'status' => 'published',
        ]);
        Review::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'rating' => 2,
            'comment' => 'Needs improvement',
            'status' => 'published',
        ]);

        $this->actingAs($customer)
            ->get(route('customer.reviews.index', ['q' => 'Helpful', 'rating' => 4]))
            ->assertOk()
            ->assertSee('Helpful and punctual')
            ->assertDontSee('Needs improvement');
    }

    public function test_customer_can_filter_job_history_without_exposing_other_statuses(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $provider = $this->provider('History Provider');
        $this->serviceRequest($customer, $provider, $this->category('Completed clean-up'), 'Finished work', 'completed');
        $this->serviceRequest($customer, $provider, $this->category('Cancelled clean-up'), 'Cancelled work', 'cancelled');

        $this->actingAs($customer)
            ->get(route('customer.history', ['status' => 'completed']))
            ->assertOk()
            ->assertSee('Completed clean-up')
            ->assertDontSee('Cancelled clean-up');
    }

    public function test_provider_can_search_services_and_filter_visibility(): void
    {
        $providerUser = User::factory()->create(['role' => 'provider']);
        $provider = $this->providerProfile($providerUser);
        $category = $this->category('Electrical work');
        ProviderService::create([
            'provider_profile_id' => $provider->id,
            'service_category_id' => $category->id,
            'title' => 'Home wiring inspection',
            'description' => 'Electrical safety check',
            'pricing_type' => 'quote',
            'is_active' => true,
        ]);
        ProviderService::create([
            'provider_profile_id' => $provider->id,
            'service_category_id' => $category->id,
            'title' => 'Hidden repair service',
            'description' => 'Older offering',
            'pricing_type' => 'quote',
            'is_active' => false,
        ]);

        $this->actingAs($providerUser)
            ->get(route('provider.services.index', ['q' => 'Home wiring', 'visibility' => 'active']))
            ->assertOk()
            ->assertSee('Home wiring inspection')
            ->assertDontSee('Hidden repair service');
    }

    public function test_provider_can_filter_customer_payments_and_payout_requests_independently(): void
    {
        $providerUser = User::factory()->create(['role' => 'provider']);
        $provider = $this->providerProfile($providerUser);
        $pendingCustomer = User::factory()->create(['role' => 'customer', 'name' => 'Pending Payment Match']);
        $paidCustomer = User::factory()->create(['role' => 'customer', 'name' => 'Paid Payment Excluded']);
        $category = $this->category('Provider earnings service');
        $pendingRequest = $this->serviceRequest($pendingCustomer, $provider, $category, 'Pending earnings job', 'completed');
        $paidRequest = $this->serviceRequest($paidCustomer, $provider, $category, 'Paid earnings job', 'completed');
        $pendingBooking = $this->booking($pendingCustomer, $provider, $pendingRequest, 'completed');
        $paidBooking = $this->booking($paidCustomer, $provider, $paidRequest, 'completed');
        Payment::create([
            'booking_id' => $pendingBooking->id,
            'customer_id' => $pendingCustomer->id,
            'amount' => 75,
            'provider_reference' => 'PROVIDER-PAYMENT-PENDING',
            'status' => 'pending',
        ]);
        Payment::create([
            'booking_id' => $paidBooking->id,
            'customer_id' => $paidCustomer->id,
            'amount' => 88,
            'provider_reference' => 'PROVIDER-PAYMENT-PAID',
            'status' => 'paid',
        ]);
        ProviderPayout::create([
            'provider_profile_id' => $provider->id,
            'requested_by' => $providerUser->id,
            'amount' => 30,
            'status' => 'requested',
        ]);
        ProviderPayout::create([
            'provider_profile_id' => $provider->id,
            'requested_by' => $providerUser->id,
            'amount' => 40,
            'status' => 'paid',
        ]);

        $this->actingAs($providerUser)
            ->get(route('provider.earnings.index', [
                'payment_q' => 'Pending Payment Match',
                'payment_status' => 'pending',
                'payout_status' => 'requested',
            ]))
            ->assertOk()
            ->assertSee('Pending Payment Match')
            ->assertDontSee('Paid Payment Excluded')
            ->assertSee('GH₵ 30.00')
            ->assertDontSee('GH₵ 40.00');
    }

    public function test_provider_can_search_reviews_and_filter_by_rating(): void
    {
        $providerUser = User::factory()->create(['role' => 'provider']);
        $provider = $this->providerProfile($providerUser);
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Review Filter Customer']);
        $serviceRequest = $this->serviceRequest($customer, $provider, $this->category('Review service'), 'Review test', 'completed');
        $booking = $this->booking($customer, $provider, $serviceRequest, 'completed');
        Review::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'rating' => 5,
            'comment' => 'Excellent workmanship',
            'status' => 'published',
        ]);
        Review::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'rating' => 3,
            'comment' => 'Average result',
            'status' => 'published',
        ]);

        $this->actingAs($providerUser)
            ->get(route('provider.reviews.index', ['q' => 'Excellent', 'rating' => 5]))
            ->assertOk()
            ->assertSee('Excellent workmanship')
            ->assertDontSee('Average result');
    }

    private function provider(string $name): ProviderProfile
    {
        return $this->providerProfile(User::factory()->create([
            'role' => 'provider',
            'name' => $name,
        ]));
    }

    private function providerProfile(User $user): ProviderProfile
    {
        return ProviderProfile::create([
            'user_id' => $user->id,
            'profession' => 'Tradesperson',
            'verification_status' => 'approved',
        ]);
    }

    private function category(string $name): ServiceCategory
    {
        return ServiceCategory::create([
            'name' => $name,
            'slug' => str()->slug($name),
            'is_active' => true,
        ]);
    }

    private function serviceRequest(
        User $customer,
        ProviderProfile $provider,
        ServiceCategory $category,
        string $description,
        string $status
    ): ServiceRequest {
        return ServiceRequest::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'service_category_id' => $category->id,
            'description' => $description,
            'city' => 'Ho',
            'status' => $status,
        ]);
    }

    private function booking(
        User $customer,
        ProviderProfile $provider,
        ServiceRequest $serviceRequest,
        string $status
    ): Booking {
        return Booking::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'service_request_id' => $serviceRequest->id,
            'status' => $status,
        ]);
    }
}
