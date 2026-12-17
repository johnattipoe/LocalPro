<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use Database\Seeders\ServiceCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceCategoryConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_and_public_category_pages_share_the_expanded_category_list(): void
    {
        $this->seed(ServiceCategorySeeder::class);

        $this->assertSame(32, ServiceCategory::where('is_active', true)->count());

        foreach ([
            '/',
            '/register?role=provider',
            '/services',
            '/professionals',
            '/professionals?view=map',
        ] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('Borehole &amp; Water Tank Installer', false);
        }
    }
}
