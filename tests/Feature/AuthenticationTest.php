<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_footer_auth_links_open_the_correct_dialog_and_account_type(): void
    {
        $this->get('/')
            ->assertSuccessful()
            ->assertSee('Sign up')
            ->assertSee('Create a customer account')
            ->assertSee('Become a professional')
            ->assertSee('Log in to LocalPro')
            ->assertSee('data-open-auth="register" data-auth-role="customer"', false)
            ->assertSee('data-open-auth="register" data-auth-role="provider"', false)
            ->assertSee('data-open-auth="login"', false)
            ->assertSee('data-auth-dialog="register"', false)
            ->assertSee('data-auth-dialog="login"', false);
    }

    public function test_customer_registration_creates_an_active_account_and_opens_services(): void
    {
        $this->fakeSms();

        $response = $this->post('/register', [
            'name' => 'Ama Kofi',
            'email' => 'ama@example.test',
            'phone' => '0240000000',
            'city' => 'Ho',
            'role' => 'customer',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ]);

        $response->assertRedirect(route('phone.verify'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'ama@example.test',
            'role' => 'customer',
            'is_active' => true,
            'phone_verification_required' => true,
            'phone_verified' => false,
        ]);
        $this->get(route('phone.verify'))->assertSuccessful()->assertSee('Six-digit code');
        $this->get(route('services.index'))->assertSuccessful();
        $this->get(route('customer.dashboard'))->assertRedirect(route('phone.verify'));
    }

    public function test_provider_registration_creates_a_pending_provider_profile(): void
    {
        $this->fakeSms();

        $response = $this->post('/register', [
            'name' => 'Kofi Mensah',
            'email' => 'kofi@example.test',
            'phone' => '0240000001',
            'city' => 'Ho',
            'role' => 'provider',
            'profession' => 'Plumber',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ]);

        $response->assertRedirect(route('phone.verify'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('provider_profiles', [
            'profession' => 'Plumber',
            'verification_status' => 'pending',
        ]);
        $this->get(route('provider.dashboard'))->assertRedirect(route('phone.verify'));
    }

    public function test_registration_does_not_send_welcome_notification_before_phone_verification(): void
    {
        $this->fakeSms();

        $response = $this->post('/register', [
            'name' => 'Adjoa Mensah',
            'email' => 'adjoa@example.test',
            'phone' => '0240000002',
            'city' => 'Ho',
            'role' => 'customer',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ]);

        $response->assertRedirect(route('phone.verify'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'adjoa@example.test', 'phone_verification_required' => true]);
    }

    public function test_customer_login_redirects_to_services_with_a_success_toast(): void
    {
        User::factory()->create([
            'name' => 'John Mensah',
            'email' => 'john@example.test',
            'role' => 'customer',
            'is_active' => true,
            'password' => Hash::make('StrongPass123'),
        ]);

        $this->post('/login', [
            'email' => 'john@example.test',
            'password' => 'StrongPass123',
        ])->assertRedirect(route('services.index'))->assertSessionHas('auth_success', 'Welcome back, John Mensah.');

        $this->assertAuthenticated();
        $this->get(route('services.index'))->assertSuccessful();
    }

    public function test_logout_shows_a_success_toast_on_the_homepage(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('logout_success', 'You have been logged out.');

        $this->assertGuest();
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-success-toast', false)
            ->assertSee('Logged out')
            ->assertSee('You have been logged out.');
    }

    public function test_expired_dashboard_sessions_open_the_login_modal_and_return_to_each_dashboard(): void
    {
        $dashboards = [
            'customer' => route('customer.dashboard'),
            'provider' => route('provider.dashboard'),
            'admin' => route('admin.dashboard'),
        ];

        foreach ($dashboards as $role => $dashboard) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
                'password' => Hash::make('StrongPass123'),
            ]);

            $this->get($dashboard)
                ->assertRedirect(route('home', ['auth' => 'login']))
                ->assertSessionHas('url.intended', $dashboard);

            $this->get(route('home', ['auth' => 'login']))
                ->assertOk()
                ->assertSee('data-auth-dialog="login"', false)
                ->assertSee('data-auto-open', false);

            $this->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'StrongPass123',
            ])->assertRedirect($dashboard);

            $this->post(route('logout'));
        }
    }

    private function fakeSms(): void
    {
        Config::set('services.sms.api_key', 'test-key');
        Config::set('services.sms.sender', 'SAILUP');
        Http::fake([
            'https://api.sailup.io/v1/sms/' => Http::response(['messages' => [['id' => 'test-message']]], 202),
        ]);
    }
}
