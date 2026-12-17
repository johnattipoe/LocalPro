<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_and_edit_a_service_category(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $category = ServiceCategory::create([
            'name' => 'Solar technician',
            'slug' => 'solar-technician',
            'description' => 'Solar installations',
            'icon' => 'sun',
            'sort_order' => 3,
        ]);
        ServiceCategory::create([
            'name' => 'Plumber',
            'slug' => 'plumber',
            'sort_order' => 4,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('<th scope="col">#</th>', false)
            ->assertSee('<td class="admin-category-row-number">1</td>', false)
            ->assertSee('<td class="admin-category-row-number">2</td>', false)
            ->assertSee('Category')
            ->assertSee('name="search"', false)
            ->assertSee('data-open-category-dialog="create"', false)
            ->assertSee('data-category-dialog="view-'.$category->id.'"', false)
            ->assertSee('data-category-dialog="edit-'.$category->id.'"', false)
            ->assertSee('data-category-dialog="delete-'.$category->id.'"', false)
            ->assertSee(route('admin.categories.update', $category))
            ->assertSee(route('admin.categories.destroy', $category))
            ->assertSee('Solar technician')
            ->assertSee('Solar installations')
            ->assertSee('name="name"', false)
            ->assertSee('name="description"', false);

        $this->put(route('admin.categories.update', $category), [
            'name' => 'Solar installer',
            'description' => 'Solar panels and inverters',
            'icon' => 'sun',
            'sort_order' => 4,
        ])->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('service_categories', [
            'id' => $category->id,
            'name' => 'Solar installer',
            'slug' => 'solar-installer',
            'description' => 'Solar panels and inverters',
            'sort_order' => 4,
        ]);
    }

    public function test_admin_can_search_categories_by_name_slug_or_description(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        ServiceCategory::create([
            'name' => 'Solar technician',
            'slug' => 'solar-technician',
            'description' => 'Panel installations',
        ]);
        ServiceCategory::create([
            'name' => 'Plumber',
            'slug' => 'plumber',
            'description' => 'Pipe repairs',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.categories.index', ['search' => 'Panel']))
            ->assertOk()
            ->assertSee('Solar technician')
            ->assertDontSee('Plumber')
            ->assertSee('name="search"', false)
            ->assertSee('value="Panel"', false);

        $this->get(route('admin.categories.index', ['search' => 'solar-technician']))
            ->assertOk()
            ->assertSee('Solar technician')
            ->assertDontSee('Plumber');
    }

    public function test_admin_category_pagination_keeps_search_and_continues_row_numbers(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        for ($index = 1; $index <= 16; $index++) {
            ServiceCategory::create([
                'name' => sprintf('Electrical category %02d', $index),
                'slug' => sprintf('electrical-category-%02d', $index),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.categories.index', ['search' => 'Electrical', 'page' => 2]))
            ->assertOk()
            ->assertSee('Electrical category 16')
            ->assertDontSee('Electrical category 01')
            ->assertSee('<td class="admin-category-row-number">16</td>', false)
            ->assertSee('aria-label="Pagination Navigation"', false)
            ->assertSee('aria-current="page">2</span>', false)
            ->assertSee('search=Electrical');
    }

    public function test_admin_can_delete_an_unused_category_and_keep_hide_action(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $category = ServiceCategory::create([
            'name' => 'Temporary category',
            'slug' => 'temporary-category',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.categories.toggle', $category))
            ->assertRedirect();
        $this->assertDatabaseHas('service_categories', ['id' => $category->id, 'is_active' => false]);

        $this->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'));
        $this->assertDatabaseMissing('service_categories', ['id' => $category->id]);
    }

    public function test_admin_can_create_a_category_from_the_add_dialog(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Add a category')
            ->assertSee(route('admin.categories.store'));

        $this->post(route('admin.categories.store'), [
            '_category_modal' => 'create',
            'name' => 'Solar technician',
            'description' => 'Solar installations',
        ])->assertRedirect();

        $this->assertDatabaseHas('service_categories', [
            'name' => 'Solar technician',
            'slug' => 'solar-technician',
            'description' => 'Solar installations',
        ]);
    }

    public function test_admin_cannot_delete_a_category_referenced_by_requests_or_provider_services(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $customer = User::factory()->create(['role' => 'customer']);
        $providerUser = User::factory()->create(['role' => 'provider']);
        $provider = ProviderProfile::create([
            'user_id' => $providerUser->id,
            'profession' => 'Electrician',
            'city' => 'Ho',
            'verification_status' => 'pending',
        ]);
        $category = ServiceCategory::create([
            'name' => 'Electrician',
            'slug' => 'electrician',
        ]);
        ServiceRequest::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'service_category_id' => $category->id,
            'description' => 'Repair a socket.',
            'city' => 'Ho',
        ]);
        ProviderService::create([
            'provider_profile_id' => $provider->id,
            'service_category_id' => $category->id,
            'title' => 'Electrical repairs',
            'pricing_type' => 'quote',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHasErrors('category');

        $this->assertDatabaseHas('service_categories', ['id' => $category->id]);
        $this->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('This category is used by 1 customer requests and 1 provider services')
            ->assertSee('hide it instead');
    }
}
