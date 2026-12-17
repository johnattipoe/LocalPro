<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_user_details_in_a_dialog(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $provider = User::factory()->create([
            'role' => 'provider',
            'name' => 'Ama Provider',
            'email' => 'ama@example.test',
            'phone' => '0240000000',
            'city' => 'Ho',
        ]);
        ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Electrician',
            'city' => 'Ho',
            'years_experience' => 8,
            'service_area' => 'Ho and nearby communities',
            'verification_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('<th scope="col">Actions</th>', false)
            ->assertSee('data-open-user-dialog="view-'.$provider->id.'"', false)
            ->assertSee('data-user-dialog="view-'.$provider->id.'"', false)
            ->assertSee('Ama Provider')
            ->assertSee('ama@example.test')
            ->assertSee('0240000000')
            ->assertSee('Electrician')
            ->assertSee('Ho and nearby communities')
            ->assertSee('Suspend');
    }

    public function test_admin_user_pagination_preserves_search_and_continues_row_numbers(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        for ($index = 1; $index <= 21; $index++) {
            User::factory()->create([
                'role' => 'customer',
                'name' => sprintf('Target User %02d', $index),
                'email' => sprintf('target%02d@example.test', $index),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['q' => 'Target', 'page' => 2]))
            ->assertOk()
            ->assertSee('Target User 21')
            ->assertDontSee('Target User 01')
            ->assertSee('<td class="admin-user-row-number">21</td>', false)
            ->assertSee('aria-label="Pagination Navigation"', false)
            ->assertSee('q=Target&amp;page=1', false);
    }

    public function test_admin_can_view_and_suspend_a_customer_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $customer = User::factory()->create([
            'role' => 'customer',
            'name' => 'Ama Customer',
            'email' => 'ama.customer@example.test',
            'phone' => '0240000000',
            'city' => 'Ho',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['q' => 'Ama Customer']))
            ->assertOk()
            ->assertSee('Ama Customer')
            ->assertSee('Customer')
            ->assertSee('data-user-dialog="view-'.$customer->id.'"', false)
            ->assertSee('Suspend');

        $this->patch(route('admin.users.toggle', $customer))
            ->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $customer->id, 'is_active' => false]);

        $this->get(route('admin.users.index', ['q' => 'Ama Customer']))
            ->assertOk()
            ->assertSee('Restore');
    }
}
