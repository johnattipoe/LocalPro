<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PortalPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\ServiceCategorySeeder::class);
    }

    public function test_customer_portal_pages_render(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->assertSame('customer', $customer->role);
        $this->assertTrue($customer->is_active);

        foreach ([
            '/customer/dashboard', '/customer/profile', '/customer/payments', '/customer/history',
            '/customer/settings', '/customer/reviews', '/customer/requests', '/customer/bookings',
        ] as $path) {
            $this->actingAs($customer)->get($path)->assertSuccessful($path);
        }
    }

    public function test_provider_portal_pages_render(): void
    {
        $provider = User::factory()->create(['role' => 'provider']);
        ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'pending',
        ]);

        foreach ([
            '/provider/dashboard', '/provider/bookings', '/provider/profile', '/provider/settings',
            '/provider/availability', '/provider/verification', '/provider/earnings', '/provider/reviews',
            '/provider/services', '/provider/services/create',
        ] as $path) {
            $this->actingAs($provider)->get($path)->assertSuccessful($path);
        }
    }

    public function test_admin_portal_pages_render(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([
            '/admin/dashboard', '/admin/users', '/admin/providers', '/admin/categories', '/admin/bookings',
            '/admin/reports', '/admin/analytics', '/admin/payments', '/admin/payouts', '/admin/support', '/admin/profile', '/admin/settings',
        ] as $path) {
            $this->actingAs($admin)->get($path)->assertSuccessful($path);
        }
    }

    public function test_expanded_categories_appear_in_customer_provider_and_admin_pages(): void
    {
        $categoryName = 'Borehole & Water Tank Installer';
        $customer = User::factory()->create(['role' => 'customer']);
        $provider = User::factory()->create(['role' => 'provider']);
        ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'pending',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($customer)->get('/customer/dashboard')
            ->assertSuccessful()
            ->assertSee($categoryName);

        $this->actingAs($provider)->get('/provider/services/create')
            ->assertSuccessful()
            ->assertSee($categoryName);

        $this->actingAs($admin)->get('/admin/categories')
            ->assertSuccessful()
            ->assertSee($categoryName);
    }

    public function test_admin_profile_is_accessible_from_navigation_and_updates_account_details(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'name' => 'Admin User',
            'email' => 'admin-profile@example.test',
            'city' => 'Ho',
        ]);

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertSuccessful()
            ->assertSee(route('admin.profile.edit'));

        $this->actingAs($admin)->get('/')
            ->assertSuccessful()
            ->assertSee(route('admin.profile.edit'));

        $this->actingAs($admin)->put('/admin/profile', [
            'name' => 'Updated Admin',
            'email' => 'admin-updated@example.test',
            'phone' => '0241234567',
            'city' => 'Hohoe',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'name' => 'Updated Admin',
            'email' => 'admin-updated@example.test',
            'phone' => '0241234567',
            'city' => 'Hohoe',
        ]);
    }

    public function test_admin_can_change_password_from_profile_page(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'password' => Hash::make('OldPassword123'),
        ]);

        $this->actingAs($admin)->from('/admin/profile')
            ->put('/admin/profile/password', [
                'current_password' => 'WrongPassword',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertRedirect('/admin/profile')
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('OldPassword123', $admin->fresh()->password));

        $this->actingAs($admin)->from('/admin/profile')
            ->put('/admin/profile/password', [
                'current_password' => 'OldPassword123',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertRedirect('/admin/profile')
            ->assertSessionHas('password_status', 'Your password has been updated.');

        $this->assertTrue(Hash::check('NewPassword123', $admin->fresh()->password));
    }

    public function test_customer_can_change_password_from_profile_page(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
            'password' => Hash::make('CustomerOld123'),
        ]);

        $this->actingAs($customer)->get('/customer/profile')
            ->assertSuccessful()
            ->assertSee(route('customer.profile.password'));

        $this->actingAs($customer)->from('/customer/profile')
            ->put('/customer/profile/password', [
                'current_password' => 'WrongPassword',
                'password' => 'CustomerNew123',
                'password_confirmation' => 'CustomerNew123',
            ])
            ->assertRedirect('/customer/profile')
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('CustomerOld123', $customer->fresh()->password));

        $this->actingAs($customer)->from('/customer/profile')
            ->put('/customer/profile/password', [
                'current_password' => 'CustomerOld123',
                'password' => 'CustomerNew123',
                'password_confirmation' => 'CustomerNew123',
            ])
            ->assertRedirect('/customer/profile')
            ->assertSessionHas('password_status', 'Your password has been updated.');

        $this->assertTrue(Hash::check('CustomerNew123', $customer->fresh()->password));
    }

    public function test_provider_can_change_password_from_settings_page(): void
    {
        $provider = User::factory()->create([
            'role' => 'provider',
            'password' => Hash::make('ProviderOld123'),
        ]);
        ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'pending',
        ]);

        $this->actingAs($provider)->get('/provider/settings')
            ->assertSuccessful()
            ->assertSee(route('provider.settings.password'));

        $this->actingAs($provider)->from('/provider/settings')
            ->put('/provider/settings/password', [
                'current_password' => 'WrongPassword',
                'password' => 'ProviderNew123',
                'password_confirmation' => 'ProviderNew123',
            ])
            ->assertRedirect('/provider/settings')
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('ProviderOld123', $provider->fresh()->password));

        $this->actingAs($provider)->from('/provider/settings')
            ->put('/provider/settings/password', [
                'current_password' => 'ProviderOld123',
                'password' => 'ProviderNew123',
                'password_confirmation' => 'ProviderNew123',
            ])
            ->assertRedirect('/provider/settings')
            ->assertSessionHas('password_status', 'Your password has been updated.');

        $this->assertTrue(Hash::check('ProviderNew123', $provider->fresh()->password));
    }

    public function test_admin_dashboard_aggregates_user_period_counts(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'created_at' => now()->subDays(10),
        ]);
        User::factory()->create([
            'role' => 'customer',
            'created_at' => now()->subDays(5),
        ]);
        User::factory()->create([
            'role' => 'customer',
            'created_at' => now()->subDays(45),
        ]);

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertSuccessful()
            ->assertViewHas('stats', fn ($stats) => $stats['users'] === 3 && $stats['users_change'] === 100);
    }

    public function test_admin_dashboard_handles_pending_profiles_without_users(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        ProviderProfile::create([
            'user_id' => 99999,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'pending',
        ]);

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertSuccessful()
            ->assertSee('Deleted account');
    }
}
