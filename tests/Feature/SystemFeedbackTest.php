<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\SupportTicket;
use App\Notifications\SupportTicketUpdateEmailNotification\SupportTicketUpdateEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SystemFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_and_providers_can_open_the_feedback_form_from_their_account_menu(): void
    {
        foreach (['customer', 'provider'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get(route('contact'))
                ->assertSuccessful()
                ->assertSee('Report a problem / Send feedback');
        }
    }

    public function test_system_feedback_is_saved_and_visible_in_the_admin_support_inbox(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $message = 'The services page did not load after I selected a category.';

        $this->actingAs($customer)
            ->post(route('contact.store'), [
                'name' => $customer->name,
                'email' => $customer->email,
                'topic' => 'system_feedback',
                'message' => $message,
            ])
            ->assertRedirect(route('contact'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('support_tickets', [
            'user_id' => $customer->id,
            'topic' => 'system_feedback',
            'message' => $message,
        ]);

        SupportTicket::create([
            'name' => 'Other requester',
            'email' => 'other@example.test',
            'topic' => 'account',
            'message' => 'I need help with account access.',
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)
            ->get(route('admin.support.index'))
            ->assertSuccessful()
            ->assertSee('System feedback')
            ->assertSee('1 open')
            ->assertSee($message);

        $this->get(route('admin.support.index', ['topic' => 'system_feedback']))
            ->assertSuccessful()
            ->assertSee('System feedback')
            ->assertSee($message)
            ->assertDontSee('Other requester');
    }

    public function test_support_ticket_status_and_response_update_emails_the_requester(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $ticket = SupportTicket::create([
            'name' => 'Ticket Owner',
            'email' => 'owner@example.test',
            'topic' => 'account',
            'message' => 'I need help signing into my account.',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.support.index'))
            ->patch(route('admin.support.update', $ticket), [
                'status' => 'resolved',
                'admin_response' => 'Your account access has been restored.',
            ])
            ->assertRedirect(route('admin.support.index'));

        Notification::assertSentOnDemand(
            SupportTicketUpdateEmailNotification::class,
            fn ($notification) => $notification->toMail((object) [])->subject
                === 'LocalPro support ticket update: Account'
        );
    }
}
