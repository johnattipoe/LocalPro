<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\ServiceCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileMarketplaceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_marketplace_request_favorites_profile_and_cancellation_use_database_records(): void
    {
        $this->seed(ServiceCategorySeeder::class);
        $category = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $providerUser = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        $profile = ProviderProfile::create([
            'user_id' => $providerUser->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
            'accepting_requests' => true,
        ]);
        Sanctum::actingAs($customer);

        $this->getJson('/api/mobile/customer/home')
            ->assertOk()
            ->assertJsonPath('professionals.0.id', $profile->id);
        $this->getJson('/api/mobile/customer/services?q=plumb&city=Ho')
            ->assertOk()
            ->assertJsonPath('professionals.0.id', $profile->id);

        $this->putJson("/api/mobile/customer/favorites/{$profile->id}")
            ->assertOk();
        $this->assertDatabaseHas('favorite_providers', [
            'user_id' => $customer->id,
            'provider_profile_id' => $profile->id,
        ]);

        $response = $this->postJson('/api/mobile/customer/requests', [
            'provider_profile_id' => $profile->id,
            'service_category_id' => $category->id,
            'description' => 'Please repair the leaking kitchen sink and replace its tap.',
            'city' => 'Ho',
            'address' => 'Near Ho Market',
        ])->assertCreated()->assertJsonPath('request.status', 'pending');

        $requestId = $response->json('request.id');
        $this->assertDatabaseHas('service_requests', ['id' => $requestId, 'customer_id' => $customer->id, 'status' => 'pending']);
        $this->assertDatabaseHas('bookings', ['service_request_id' => $requestId, 'customer_id' => $customer->id, 'status' => 'pending']);
        $this->getJson('/api/mobile/customer/bookings')->assertOk()->assertJsonPath('bookings.0.request_id', $requestId);
        $this->patchJson("/api/mobile/customer/requests/{$requestId}/cancel")->assertOk();
        $this->assertDatabaseHas('service_requests', ['id' => $requestId, 'status' => 'cancelled']);
        $this->assertDatabaseHas('bookings', ['service_request_id' => $requestId, 'status' => 'cancelled']);

        $this->patchJson('/api/mobile/customer/profile', ['name' => 'Customer Updated', 'phone' => '+233200000001', 'city' => 'Hohoe'])
            ->assertOk()->assertJsonPath('user.city', 'Hohoe');
        $this->assertDatabaseHas('users', ['id' => $customer->id, 'name' => 'Customer Updated', 'city' => 'Hohoe']);
    }

    public function test_provider_dashboard_availability_and_service_management_persist_changes(): void
    {
        $this->seed(ServiceCategorySeeder::class);
        $category = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $user = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        $profile = ProviderProfile::create([
            'user_id' => $user->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
            'accepting_requests' => true,
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/mobile/provider/dashboard')->assertOk()->assertJsonPath('profile.id', $profile->id);
        $this->patchJson('/api/mobile/provider/profile', [
            'name' => 'Kwame Provider',
            'phone' => '+233200000002',
            'bio' => 'Experienced local plumber.',
            'years_experience' => 8,
            'experience_summary' => 'Residential and commercial plumbing.',
            'city' => 'Hohoe',
            'service_area' => 'Hohoe and nearby communities',
            'location_address' => 'Near Hohoe Market',
            'service_mode' => 'both',
            'starting_price' => 125,
        ])->assertOk()->assertJsonPath('profile.location_address', 'Near Hohoe Market');
        $this->assertDatabaseHas('provider_profiles', [
            'id' => $profile->id,
            'location_address' => 'Near Hohoe Market',
            'service_mode' => 'both',
            'starting_price' => 125,
        ]);        $this->patchJson('/api/mobile/provider/availability', [
            'accepting_requests' => false,
            'availability_days' => ['Monday', 'Wednesday'],
            'availability_start' => '09:00',
            'availability_end' => '17:00',
        ])->assertOk();
        $this->assertDatabaseHas('provider_profiles', ['id' => $profile->id, 'accepting_requests' => false]);
        $this->assertSame(['Monday', 'Wednesday'], $profile->fresh()->availability['days']);

        $created = $this->postJson('/api/mobile/provider/services', [
            'service_category_id' => $category->id,
            'title' => 'Kitchen pipe repair',
            'description' => 'Repair leaking pipes and taps.',
            'pricing_type' => 'fixed',
            'price' => 120,
        ])->assertCreated()->assertJsonPath('service.is_active', true);
        $serviceId = $created->json('service.id');
        $this->putJson("/api/mobile/provider/services/{$serviceId}", [
            'title' => 'Kitchen and bathroom pipe repair',
            'description' => 'Repair leaking pipes and taps.',
            'pricing_type' => 'fixed',
            'price' => 150,
        ])->assertOk();
        $this->patchJson("/api/mobile/provider/services/{$serviceId}", ['is_active' => false])->assertOk();
        $this->assertDatabaseHas('provider_services', [
            'id' => $serviceId,
            'provider_profile_id' => $profile->id,
            'title' => 'Kitchen and bathroom pipe repair',
            'price' => 150,
            'is_active' => false,
        ]);
        $this->getJson('/api/mobile/provider/services')->assertOk()->assertJsonPath('services.0.id', $serviceId);
        $this->getJson('/api/mobile/provider/earnings')->assertOk();
    }
    public function test_mobile_user_can_change_password_and_incorrect_current_password_is_rejected(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
            'password' => bcrypt('old-password-123'),
        ]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/mobile/auth/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->patchJson('/api/mobile/auth/password', [
            'current_password' => 'old-password-123',
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertOk()->assertJsonPath('message', 'Your password was changed. Other mobile sessions have been signed out.');

        $this->assertTrue(password_verify('new-password-456', $user->fresh()->password));
    }

}