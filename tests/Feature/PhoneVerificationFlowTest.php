<?php

namespace Tests\Feature;

use App\Models\PhoneVerificationChallenge;
use App\Models\User;
use App\Services\NotificationService\SmsService;
use App\Services\PhoneVerificationService\PhoneVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneVerificationFlowTest extends TestCase
{
    use RefreshDatabase;

    private ?string $sentCode = null;

    public function test_mobile_signup_stays_pending_until_the_sms_code_is_verified(): void
    {
        $this->mockSms();

        $signup = $this->postJson('/api/mobile/auth/register', [
            'name' => 'Ama Kofi',
            'email' => 'ama-mobile@example.test',
            'phone' => '0240000010',
            'city' => 'Ho',
            'role' => 'customer',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])->assertStatus(202)
            ->assertJsonPath('verification_required', true)
            ->assertJsonPath('phone', '+233240000010');

        $token = $signup->json('challenge_token');
        $this->assertIsString($token);
        $this->assertDatabaseHas('users', [
            'email' => 'ama-mobile@example.test',
            'phone_verified' => false,
            'phone_verification_required' => true,
        ]);
        $storedChallenge = PhoneVerificationChallenge::firstOrFail();
        $this->assertGreaterThan(
            now()->timestamp,
            $storedChallenge->expires_at->timestamp,
            'Stored expiry '.$storedChallenge->expires_at->toDateTimeString().' is not after '.now()->toDateTimeString()
        );

        $verified = $this->postJson('/api/mobile/auth/verify-phone', [
            'challenge_token' => $token,
            'code' => $this->sentCode,
        ]);
        $this->assertSame(200, $verified->status(), $verified->getContent());
        $verified->assertJsonPath('user.phone', '+233240000010')
            ->assertJsonStructure(['token', 'user']);

        $user = User::where('email', 'ama-mobile@example.test')->firstOrFail();
        $this->assertTrue($user->fresh()->phone_verified);
        $this->assertFalse($user->fresh()->phone_verification_required);
    }

    public function test_phone_change_does_not_replace_the_active_number_until_verified(): void
    {
        $this->mockSms();
        $user = User::factory()->create([
            'phone' => '+233240000011',
            'phone_verified' => true,
            'phone_verification_required' => false,
        ]);

        $verification = app(PhoneVerificationService::class);
        $challenge = $verification->send($user, '0240000012', 'phone_change');

        $this->assertTrue($challenge['success']);
        $this->assertSame('+233240000011', $user->fresh()->phone);

        $result = $verification->verify($user, $challenge['challenge_token'], $this->sentCode);

        $this->assertTrue($result['success'], $result['error'] ?? 'Verification failed without an error message.');
        $this->assertSame('+233240000012', $user->fresh()->phone);
        $this->assertTrue($user->fresh()->phone_verified);
    }

    public function test_mobile_can_correct_the_pending_phone_number_before_verification(): void
    {
        $this->mockSms();
        $user = User::factory()->create([
            'phone' => '+233240000015',
            'phone_verified' => false,
            'phone_verification_required' => true,
        ]);
        $verification = app(PhoneVerificationService::class);
        $challenge = $verification->send($user, $user->phone, 'signup');

        $this->travel(61)->seconds();
        $updated = $this->postJson('/api/mobile/auth/change-phone', [
            'challenge_token' => $challenge['challenge_token'],
            'phone' => '0240000016',
        ])->assertOk()
            ->assertJsonPath('phone', '+233240000016')
            ->assertJsonPath('sms_sent', true);

        $newToken = $updated->json('challenge_token');
        $this->assertNotSame($challenge['challenge_token'], $newToken);
        $this->assertSame('+233240000015', $user->fresh()->phone);

        $this->postJson('/api/mobile/auth/verify-phone', [
            'challenge_token' => $newToken,
            'code' => $this->sentCode,
        ])->assertOk();
        $this->assertSame('+233240000016', $user->fresh()->phone);
    }

    public function test_five_incorrect_codes_exhaust_the_challenge(): void
    {
        $this->mockSms();
        $user = User::factory()->create([
            'phone' => '+233240000013',
            'phone_verification_required' => true,
            'phone_verified' => false,
        ]);
        $verification = app(PhoneVerificationService::class);
        $challenge = $verification->send($user, $user->phone, 'signup');
        $wrongCode = $this->sentCode === '000000' ? '000001' : '000000';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $result = $verification->verify($user, $challenge['challenge_token'], $wrongCode);
            $this->assertFalse($result['success']);
        }

        $blocked = $verification->verify($user, $challenge['challenge_token'], $this->sentCode);

        $this->assertFalse($blocked['success']);
        $this->assertSame('Too many incorrect codes. Request a new code.', $blocked['error']);
        $this->assertSame(5, PhoneVerificationChallenge::firstOrFail()->attempts);
    }

    public function test_grandfathered_accounts_are_not_required_to_verify_again(): void
    {
        $user = User::factory()->create([
            'phone' => '+233240000014',
            'phone_verified' => false,
            'phone_verification_required' => false,
        ]);

        $this->actingAs($user)
            ->get(route('phone.verify'))
            ->assertRedirect(route('services.index'));
    }

    private function mockSms(): void
    {
        $this->mock(SmsService::class, function ($mock): void {
            $mock->shouldReceive('send')->andReturnUsing(function (string $to, string $body): array {
                preg_match('/code is (\\d{6})\\./', $body, $matches);
                $this->sentCode = $matches[1] ?? null;

                return ['success' => true, 'message_id' => 'test-message'];
            });
        });
    }
}
