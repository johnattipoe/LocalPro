<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_filters_match_provider_profile_data(): void
    {
        $category = ServiceCategory::create([
            'name' => 'Plumbing',
            'slug' => 'plumbing',
            'is_active' => true,
        ]);

        $matchingProvider = $this->createProvider('Ama Plumbing', [
            'starting_price' => 75,
            'average_rating' => 4.8,
            'accepting_requests' => true,
            'response_time_hours' => 36,
            'years_experience' => 8,
        ]);
        ProviderService::create([
            'provider_profile_id' => $matchingProvider->id,
            'service_category_id' => $category->id,
            'title' => 'Pipe repair',
            'is_active' => true,
        ]);

        $nonMatchingProvider = $this->createProvider('Kofi Plumbing', [
            'starting_price' => 150,
            'average_rating' => 4.8,
            'accepting_requests' => true,
            'response_time_hours' => 12,
            'years_experience' => 2,
        ]);
        ProviderService::create([
            'provider_profile_id' => $nonMatchingProvider->id,
            'service_category_id' => $category->id,
            'title' => 'Pipe repair',
            'is_active' => true,
        ]);

        $this->get(route('professionals.index', [
            'q' => 'Pipe repair',
            'category' => 'Plumbing',
            'city' => 'Ho',
            'min_rating' => 4,
            'min_price' => 50,
            'max_price' => 100,
            'availability' => 'accepting',
            'response_time' => '24-48',
            'years_in_business' => '6-10',
        ]))
            ->assertOk()
            ->assertSee('Ama Plumbing')
            ->assertDontSee('Kofi Plumbing')
            ->assertSee('Years of experience')
            ->assertSee('6–10 years');
    }

    public function test_default_radius_is_not_reported_as_an_applied_filter_without_coordinates(): void
    {
        $this->get(route('professionals.index'))
            ->assertOk()
            ->assertSee('name="radius" min="1" max="100" step="5" value="20"', false)
            ->assertDontSee('aria-label="Active filters"', false)
            ->assertSee('data-location-status', false)
            ->assertSee('class="directory-location-control"', false)
            ->assertSee('data-location-status role="status"', false);
    }

    private function createProvider(string $name, array $attributes): ProviderProfile
    {
        $user = User::factory()->create([
            'name' => $name,
            'role' => 'provider',
            'is_active' => true,
        ]);

        return ProviderProfile::create(array_merge([
            'user_id' => $user->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
            'average_rating' => 0,
            'accepting_requests' => true,
        ], $attributes));
    }
}
