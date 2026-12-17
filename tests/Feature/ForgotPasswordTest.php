<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportException;
use Illuminate\Support\Facades\Http;
use App\Mail\SendlibertyTransport;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_user_receives_a_reset_link_and_can_set_a_new_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'customer@example.test']);
        $resetToken = null;

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status', 'If an account exists for that email, the application will attempt to send reset instructions. If they do not arrive, contact support.');

        $this->get('/forgot-password')
            ->assertSuccessful()
            ->assertSee('Reset request received')
            ->assertSee('role="status"', false)
            ->assertDontSee('data-success-toast', false)
            ->assertSee('If an account exists for that email, the application will attempt to send reset instructions. If they do not arrive, contact support.');

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$resetToken) {
            $resetToken = $notification->token;
            return true;
        });

        $this->get(route('password.reset', ['token' => $resetToken, 'email' => $user->email]))
            ->assertSuccessful()
            ->assertSee('Set a New Password');

        $this->post('/reset-password', [
            'token' => $resetToken,
            'email' => $user->email,
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewStrongPass123', $user->fresh()->password));
        $this->assertDatabaseMissing('password_resets', ['email' => $user->email]);
    }

    public function test_unknown_email_gets_the_same_confirmation_without_sending_a_notification(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'unknown@example.test'])
            ->assertRedirect()
            ->assertSessionHas('status', 'If an account exists for that email, the application will attempt to send reset instructions. If they do not arrive, contact support.')
            ->assertSessionMissing('errors');

        Notification::assertNothingSent();
    }

    public function test_modal_forgot_password_confirmation_is_shown_once_in_the_dialog(): void
    {
        Notification::fake();

        $this->from('/')
            ->post('/forgot-password', ['email' => 'unknown@example.test'])
            ->assertRedirect('/');

        $this->get('/')
            ->assertOk()
            ->assertSee('data-auth-dialog="forgot"', false)
            ->assertSee('data-auto-open', false)
            ->assertSee('nav-auth-status', false)
            ->assertSee('If an account exists for that email, the application will attempt to send reset instructions. If they do not arrive, contact support.')
            ->assertDontSee('<div class="flash-note">', false);

        Notification::assertNothingSent();
    }

    public function test_reset_email_link_opens_the_password_reset_modal(): void
    {
        $user = User::factory()->create(['email' => 'customer@example.test']);
        $token = Password::broker()->createToken($user);
        $mail = (new ResetPassword($token))->toMail($user);

        $this->assertStringContainsString('reset_token=', $mail->actionUrl);
        $this->assertStringContainsString('email=customer%40example.test', $mail->actionUrl);
        $this->assertStringContainsString('Reset Password', $mail->actionText);
        $this->assertContains(
            'Or copy and open this link: '.$mail->actionUrl,
            $mail->outroLines,
        );

        $this->get('/?reset_token=invalid&email=customer%40example.test')
            ->assertOk()
            ->assertSee('data-auth-dialog="reset"', false)
            ->assertSee('data-auto-open', false)
            ->assertSee('Reset link unavailable')
            ->assertSee('Request a new link');
    }

    public function test_local_log_mailer_explains_where_the_reset_link_is_written(): void
    {
        Config::set('mail.default', 'log');
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'local@example.test'])
            ->assertRedirect()
            ->assertSessionHas('status', 'If an account exists for that email, reset instructions are available in the local application log.');

        $this->get('/forgot-password')->assertSee('Reset request recorded locally');

        Notification::assertNothingSent();
    }

    public function test_mail_transport_failure_does_not_expose_account_existence_or_return_server_error(): void
    {
        Password::shouldReceive('sendResetLink')
            ->once()
            ->andThrow(new TransportException('Mail server unavailable.'));

        $this->post('/forgot-password', ['email' => 'customer@example.test'])
            ->assertRedirect()
            ->assertSessionHas('status', 'If an account exists for that email, the application will attempt to send reset instructions. If they do not arrive, contact support.')
            ->assertSessionMissing('errors');
    }

    public function test_sendliberty_transport_accepts_successful_api_response(): void
    {
        Http::fake([
            'https://sendliberty.com/api/send' => Http::response([
                'success' => true,
                'messageId' => 'test-message-id',
            ], 200),
        ]);

        $email = (new Email())
            ->from('LocalPro <sender@example.test>')
            ->to('customer@example.test')
            ->subject('Password reset')
            ->text('Reset your password');

        $transport = new SendlibertyTransport('test-api-key', 'LocalPro <sender@example.test>');
        $sent = $transport->send($email);

        $this->assertSame('test-message-id', $sent?->getMessageId());
        Http::assertSent(fn ($request) =>
            $request->url() === 'https://sendliberty.com/api/send'
            && $request['to'] === ['customer@example.test']
            && $request['subject'] === 'Password reset'
        );
    }

    public function test_sendliberty_transport_reports_api_rejection(): void
    {
        Http::fake([
            'https://sendliberty.com/api/send' => Http::response([
                'message' => 'Sender not allowed',
            ], 403),
        ]);

        $email = (new Email())
            ->from('LocalPro <sender@example.test>')
            ->to('customer@example.test')
            ->subject('Password reset')
            ->text('Reset your password');

        $transport = new SendlibertyTransport('test-api-key', 'LocalPro <sender@example.test>');

        $this->expectException(TransportException::class);
        $transport->send($email);
    }

    public function test_ssl_mail_failure_does_not_expose_account_existence_or_return_server_error(): void
    {
        Password::shouldReceive('sendResetLink')
            ->once()
            ->andThrow(new \ErrorException('stream_socket_enable_crypto(): SSL operation failed'));

        $this->post('/forgot-password', ['email' => 'customer@example.test'])
            ->assertRedirect()
            ->assertSessionHas('status', 'If an account exists for that email, the application will attempt to send reset instructions. If they do not arrive, contact support.')
            ->assertSessionMissing('errors');
    }

    public function test_reset_rejects_a_password_that_does_not_match_confirmation(): void
    {
        $this->from('/reset-password/test-token')->post('/reset-password', [
            'token' => 'test-token',
            'email' => 'person@example.test',
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'DifferentPass123',
        ])->assertRedirect('/reset-password/test-token')->assertSessionHasErrors('password');
    }
}
